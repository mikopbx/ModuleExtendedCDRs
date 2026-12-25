<?php
/*
 * MikoPBX - free phone system for small business
 * Copyright © 2017-2026 Alexey Portnov and Nikolay Beketov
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
 * Direction of calls whose origin HistoryParser cannot see.
 *
 * HistoryParser knows only the extensions of this PBX and takes everybody else for a client. That
 * turned calls imported from external PBXs (from_account "fs-…") and calls originated by dialers
 * (Local channel) into incoming ones. The import modules put the employee's number into the
 * employee's channel, which tells the direction exactly; DID does not: it may be empty for
 * incoming calls and filled for outgoing ones.
 */
final class CallDirection
{
    /** Same values as CallHistory::CALL_TYPE_*; the class must work without Phalcon models. */
    public const INNER = '0';
    public const OUTGOING = '1';
    public const INCOMING = '2';

    private const IMPORT_PREFIX = 'fs-';

    /**
     * @param array $leg First leg of the call: src_num, dst_num, src_chan, dst_chan, did, from_account.
     * @return string|null Call type; null when the leg gives no evidence.
     */
    public static function detect(array $leg): ?string
    {
        $source = (string)($leg['src_num'] ?? '');
        $target = (string)($leg['dst_num'] ?? '');
        $channel = (string)($leg['src_chan'] ?? '');
        $did = (string)($leg['did'] ?? '');
        if (!self::isImported($leg)) {
            if (stripos($channel, 'Local/') !== 0 || $did !== '' || (string)($leg['from_account'] ?? '') !== '') {
                return null;
            }
            // The PBX itself originated the call: click-to-call between extensions, or a dialer/callback.
            if (self::isShort($source) && self::isShort($target)) {
                return self::INNER;
            }
            return strlen($target) > 6 ? self::OUTGOING : null;
        }
        // MTS: "mts_<trunk>" is the employee's line; two employees talk without a trunk and a DID.
        if (strpos($channel, 'PJSIP/mts_') === 0) {
            return self::OUTGOING;
        }
        if (strpos($channel, 'PJSIP/mts-') === 0) {
            return $did === '' || self::isShort($source) ? self::INNER : self::INCOMING;
        }
        if (self::isOwner($channel, $source)) {
            return self::isShort($source) && self::isShort($target) ? self::INNER : self::OUTGOING;
        }
        if (self::isOwner((string)($leg['dst_chan'] ?? ''), $target)) {
            return self::isShort($source) ? self::INNER : self::INCOMING;
        }
        return $did === '' || self::isShort($source) ? null : self::INCOMING;
    }

    public static function isImported(array $leg): bool
    {
        return strpos((string)($leg['from_account'] ?? ''), self::IMPORT_PREFIX) === 0;
    }

    public static function isShort(string $number): bool
    {
        return preg_match('/^\d{1,6}$/D', $number) === 1;
    }

    private static function isOwner(string $channel, string $number): bool
    {
        // "PJSIP/telfin-501-<id>", Megafon: "PJSIP/701-<id>".
        return $number !== '' && preg_match('~[/-]' . preg_quote($number, '~') . '-~', $channel) === 1;
    }
}
