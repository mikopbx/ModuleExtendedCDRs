<?php

declare(strict_types=1);
namespace Modules\ModuleExtendedCDRs\Lib;

use MikoPBX\Core\System\Directories;
use MikoPBX\Core\System\Util;
use MikoPBX\Core\System\Processes;
use RuntimeException;

/** PBX-specific selection and process integration around the testable job/cache store. */
final class RecordingArchiveService
{
    public static function root(): string
    {
        return MikoPBXVersion::getDefaultDi()->getShared('config')->path('core.tempDir').'/ModuleExtendedCDRsArchiveJobs';
    }
    public static function jobs(): RecordingArchiveJobs { return new RecordingArchiveJobs(self::root()); }

    public static function launch(string $id): void
    {
        $command = escapeshellarg(Util::which('php')).' '.escapeshellarg(dirname(__DIR__).'/bin/recording-archive.php')
            .' '.escapeshellarg($id);
        Processes::mwExecBg($command);
    }

    public static function revision(): string
    {
        $files=glob(dirname(__DIR__).'/db/*.db*')?:[];
        $groups=dirname(__DIR__,2).'/ModuleUsersGroups/db';
        foreach(glob($groups.'/*.db*')?:[] as $path) $files[]=$path;
        $data=[];
        foreach($files as $path){
            clearstatcache(true,$path);$s=@stat($path);
            if($s!==false)$data[$path]=[$s['ino'],$s['size'],$s['mtime'],$s['ctime']];
        }
        return hash('sha256',json_encode($data).filemtime(__FILE__));
    }

    /**
     * @param callable|null $fetchOffloaded Test seam: fn(int $coreCdrId, string $ext, string $dir): ?string.
     *                                      Defaults to Core's v3 download (see fetchViaCore()).
     */
    public static function build(array $input, callable $progress, string $target, ?callable $fetchOffloaded = null): array
    {
        $report=new GetReport($input['acl']);
        // No report totals are needed for an archive. Limit selection before materializing all history.
        $view=$report->history($input['search'],null,5001,false);
        if(count($view->data)>5000)throw new RuntimeException('archive_too_large');
        $records=[];
        foreach($view->data as $call){
            foreach(($call['4']??[]) as $leg){
                if(!is_array($leg)||empty($leg['recordingfile']))continue;
                if(count($records)>=5000)throw new RuntimeException('archive_too_large');
                $records[]=['path'=>(string)$leg['recordingfile'],'name'=>(string)($leg['prettyFilename']??'recording'),
                    'core'=>(int)($leg['core_cdr_id']??0)];
            }
        }
        $monitor=Directories::getDir(Directories::AST_MONITOR_DIR);
        // CDR paths are trusted only inside the monitor directory.
        $policy=new RecordingPathPolicy($monitor);
        // Recordings Core moved to S3 are fetched into a job-private directory, which is trusted
        // only for files this worker downloaded there itself.
        $canFetch=$fetchOffloaded!==null || self::coreSupportsExternalStorage();
        $fetchOffloaded=$fetchOffloaded ?? [self::class,'fetchViaCore'];
        $fetchDir=$target.'.fetch';
        $packPolicy=$policy;
        $manifest=[];$unique=[];$missing=0;$seen=[];
        try{
            foreach($records as $index=>$record){
                if(isset($seen[$record['path']]))continue;
                $seen[$record['path']]=true;
                $allowed=$policy->validate($record['path']);
                $fetched=false;
                if((!$allowed->isAllowed()||$allowed->path()===null) && $canFetch && $record['core']>0
                    && $policy->isStoredUnderRecordingRoot($record['path'])){
                    $progress($index,count($records));
                    if(!is_dir($fetchDir) && !@mkdir($fetchDir,0700,true) && !is_dir($fetchDir)){
                        throw new RuntimeException('archive_build_failed');
                    }
                    if($packPolicy===$policy)$packPolicy=new RecordingPathPolicy($monitor,[],[$fetchDir]);
                    $ext=strtolower((string)pathinfo($record['path'],PATHINFO_EXTENSION));
                    $local=$fetchOffloaded($record['core'],$ext,$fetchDir);
                    if(is_string($local) && $local!==''){
                        $allowed=$packPolicy->validate($local);
                        $fetched=true;
                    }
                }
                if(!$allowed->isAllowed()||$allowed->path()===null){$missing++;continue;}
                $path=$allowed->path();
                if(isset($manifest[$path]))continue;
                $stat=@stat($path);if($stat===false){$missing++;continue;}
                // Downloaded copies are deleted after packing, so they cannot take part in the
                // freshness check of a cached archive; local recordings do.
                if(!$fetched)$manifest[$path]=[$stat['ino'],$stat['size'],$stat['mtime'],$stat['ctime']];
                $unique[]=['path'=>$path,'name'=>$record['name']];
            }
            // Temporary build files are isolated so a killed worker's partial archive can be removed later.
            $dir=$target.'.work';
            $archive=(new RecordingArchiveBuilder($packPolicy,$dir))->build($unique,$progress);
            if(!rename($archive->path(),$target))throw new RuntimeException('archive_build_failed');
            @rmdir($dir);
        } finally {
            self::removeDir($fetchDir);
        }
        return ['manifest'=>$manifest,'missing'=>$missing+$archive->skippedCount()];
    }

    /**
     * Cores with S3 recording storage (StorageAdapter) may have removed old recordings from the
     * local disk. Older cores (e.g. 2024.1.x) have no S3: every recording is local, nothing to fetch.
     */
    private static function coreSupportsExternalStorage(): bool
    {
        return class_exists('MikoPBX\Core\System\Storage\StorageAdapter');
    }

    /**
     * Downloads a recording through Core's own v3 endpoint. Core resolves it as root (local disk,
     * recordings cache or S3); this worker runs as www and cannot open Core's recording storage DB.
     */
    private static function fetchViaCore(int $coreCdrId, string $ext, string $dir): ?string
    {
        if(!function_exists('curl_init') || !preg_match('/^[a-z0-9]{1,8}$/',$ext))return null;
        $urls=PlaybackToken::urlsFor($coreCdrId);
        if($urls===null)return null;
        $port=(int)\MikoPBX\Common\Models\PbxSettings::getValueByKey('WEBPort');
        $url='http://127.0.0.1:'.($port>0?$port:80).$urls['download_url'];
        $path=$dir.'/'.bin2hex(random_bytes(12)).'.'.$ext;
        $fp=@fopen($path,'wb');
        if($fp===false)return null;
        $ch=curl_init($url);
        curl_setopt_array($ch,[CURLOPT_FILE=>$fp,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_MAXREDIRS=>3,
            CURLOPT_SSL_VERIFYPEER=>false,CURLOPT_SSL_VERIFYHOST=>0,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>300]);
        $ok=curl_exec($ch)!==false;
        $code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        $type=(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE);
        curl_close($ch);fclose($fp);
        if(!$ok || $code!==200 || stripos($type,'audio/')!==0 || (int)@filesize($path)===0){
            @unlink($path);
            return null;
        }
        return $path;
    }

    private static function removeDir(string $dir): void
    {
        if(!is_dir($dir))return;
        foreach(glob($dir.'/*')?:[] as $file)@unlink($file);
        @rmdir($dir);
    }
}
