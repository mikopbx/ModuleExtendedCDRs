<?php
/*
 * MikoPBX - free phone system for small business
 * Copyright © 2017-2024 Alexey Portnov and Nikolay Beketov
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with this program.
 * If not, see <https://www.gnu.org/licenses/>.
 */

namespace Modules\ModuleExtendedCDRs\Lib;

/**
 * Mints temporary recording-playback tokens compatible with Core's v3 CDR endpoints.
 *
 * Core serves recordings only through the PUBLIC token-guarded endpoints
 * /pbxcore/api/v3/cdr:playback and :download, because an <audio> tag cannot send an
 * Authorization header. The token is a Redis key cdr_playback_token:<token> -> <cdr_id>
 * (1h TTL), which PlaybackAction resolves to CallDetailRecords::findFirst(id)->recordingfile.
 * This mirrors Core's DataStructure::generatePlaybackToken so the module's own report can
 * produce the same working URLs for each row.
 */
class PlaybackToken
{
    private const REDIS_KEY_PREFIX = 'cdr_playback_token:';
    private const TTL_SECONDS = 3600;

    /**
     * Mint a token for the given Core CDR id and return the v3 playback/download URLs.
     *
     * @param int $coreCdrId Live Core CallDetailRecords id (> 0).
     * @return array{playback_url:string, download_url:string}|null URLs, or null when a
     *         token cannot be issued (no id, CLI, or Redis unavailable) — caller then
     *         hides the player for that row instead of emitting a broken URL.
     */
    public static function urlsFor(int $coreCdrId): ?array
    {
        if ($coreCdrId <= 0) {
            return null;
        }
        try {
            $di = MikoPBXVersion::getDefaultDi();
            if ($di === null || !$di->has('redis')) {
                return null;
            }
            $token = bin2hex(random_bytes(16));
            $di->getShared('redis')->setex(self::REDIS_KEY_PREFIX . $token, self::TTL_SECONDS, $coreCdrId);
            return [
                'playback_url' => '/pbxcore/api/v3/cdr:playback?token=' . $token,
                'download_url' => '/pbxcore/api/v3/cdr:download?token=' . $token,
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }
}
