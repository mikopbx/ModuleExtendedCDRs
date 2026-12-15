<?php

declare(strict_types=1);

namespace Modules\ModuleExtendedCDRs\Lib;

final class RecordingPathPolicy
{
    private string $recordingRoot;

    /** Root as configured (may be a symlinked path, the form stored in CDR). */
    private string $configuredRoot;

    /** @var string[] Extra trusted roots, e.g. Core's local cache of recordings fetched from S3. */
    private array $additionalRoots = [];

    /** @var array<string,string> */
    private array $mimeTypes;

    /**
     * @param array<string,string> $mimeTypes
     * @param string[] $additionalRoots Optional extra roots; missing directories are ignored.
     */
    public function __construct(string $recordingRoot, array $mimeTypes = [], array $additionalRoots = [])
    {
        $realRoot = realpath($recordingRoot);
        if ($realRoot === false || !is_dir($realRoot)) {
            throw new \InvalidArgumentException('Recording root does not exist');
        }

        $this->recordingRoot = rtrim($realRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $this->configuredRoot = rtrim($recordingRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        foreach ($additionalRoots as $root) {
            $realExtra = is_string($root) && $root !== '' ? realpath($root) : false;
            if ($realExtra !== false && is_dir($realExtra)) {
                $this->additionalRoots[] = rtrim($realExtra, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            }
        }
        $this->mimeTypes = $mimeTypes ?: [
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'webm' => 'audio/webm',
        ];
    }

    public function validate(string $candidate): RecordingPathResult
    {
        if ($candidate === '' || strpos($candidate, "\0") !== false
            || preg_match('~^[a-z][a-z0-9+.-]*://~i', $candidate) === 1) {
            return RecordingPathResult::rejected('invalid_recording_path', 404);
        }

        $realCandidate = realpath($candidate);
        if ($realCandidate === false || !is_file($realCandidate)) {
            return RecordingPathResult::rejected('missing_recording', 404);
        }

        if (!$this->isInsideTrustedRoot($realCandidate)) {
            return RecordingPathResult::rejected('outside_recording_root', 404);
        }

        $extension = strtolower((string) pathinfo($realCandidate, PATHINFO_EXTENSION));
        if (!array_key_exists($extension, $this->mimeTypes)) {
            return RecordingPathResult::rejected('unsupported_media_type', 415);
        }

        if (!is_readable($realCandidate)) {
            return RecordingPathResult::rejected('missing_recording', 404);
        }

        return RecordingPathResult::allowed(
            $realCandidate,
            $this->mimeTypes[$extension],
            basename($realCandidate)
        );
    }

    /**
     * True when a path stored in CDR names a file under the recording root, without touching
     * the filesystem (the file may have been moved to external storage).
     */
    public function isStoredUnderRecordingRoot(string $candidate): bool
    {
        if ($candidate === '' || strpos($candidate, "\0") !== false || $candidate[0] !== DIRECTORY_SEPARATOR
            || preg_match('~(^|/)\.\.?(/|$)~', $candidate) === 1) {
            return false;
        }
        return strpos($candidate, $this->recordingRoot) === 0 || strpos($candidate, $this->configuredRoot) === 0;
    }

    private function isInsideTrustedRoot(string $realCandidate): bool
    {
        foreach (array_merge([$this->recordingRoot], $this->additionalRoots) as $root) {
            if (strpos($realCandidate . DIRECTORY_SEPARATOR, $root) === 0) {
                return true;
            }
        }
        return false;
    }
}
