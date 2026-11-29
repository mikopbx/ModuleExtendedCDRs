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

use MikoPBX\AdminCabinet\Controllers\SessionController;
use MikoPBX\Common\Providers\JwtProvider;
use MikoPBX\Common\Providers\SessionProvider;
use MikoPBX\Core\System\Util;

/**
 * Builds the session context passed to the APPLY_ACL_FILTERS_TO_CDR_QUERY hook.
 *
 * Since ModuleUsersUI commit 02fa6fb the hook reads the user role only from the
 * context argument. The MikoPBX admin cabinet is JWT-based: the role lives in the
 * JWT (Bearer header for AJAX requests, refreshToken cookie for page loads), not
 * in the PHP session. Without passing that role the ACL filter is silently skipped
 * and a restricted user sees all CDR records. This helper resolves the role the
 * same way the core SecurityPlugin does and shapes it for the hook.
 */
class AclContext
{
    /**
     * Build the ACL context for the current admin web request.
     *
     * Returns an empty array for the legitimate "no restriction" cases (CLI
     * workers, no DI, or an authenticated user without a ModuleUsersUI role). If
     * resolving the role of an authenticated user fails unexpectedly, it throws
     * instead of returning [] — so a broken permission lookup denies the report
     * rather than silently exposing the full CDR set.
     *
     * @return array Context with the 'role' key, or [] when no restriction applies.
     * @throws \RuntimeException When the ACL context cannot be resolved.
     */
    public static function fromWebSession(): array
    {
        if (php_sapi_name() === 'cli') {
            return [];
        }
        try {
            $di = MikoPBXVersion::getDefaultDi();
            if ($di === null) {
                return [];
            }
            $role = self::resolveRole($di);
            if (empty($role)) {
                // Not a role-restricted ModuleUsersUI user (e.g. a full-access
                // admin, or an install without ModuleUsersUI): no restriction.
                return [];
            }
            return ['role' => $role];
        } catch (\Throwable $e) {
            // Fail CLOSED: an unexpected error while resolving an authenticated user's
            // role must not silently drop the ACL filter and expose the full CDR set.
            // The legitimate "no restriction" cases return [] above without throwing.
            Util::sysLogMsg(self::class, 'Failed to resolve ACL context, denying report: ' . get_class($e) . ': ' . $e->getMessage());
            throw new \RuntimeException('acl_context_unavailable', 0, $e);
        }
    }

    /**
     * Resolve the current user role, mirroring SecurityPlugin::extractRoleFromJwt():
     * JWT Bearer header first, then refreshToken cookie, with a legacy PHP-session
     * fallback for older cores that stored the role in the session.
     *
     * @param \Phalcon\Di\DiInterface $di
     * @return string|null The role string, or null when none applies.
     */
    private static function resolveRole($di): ?string
    {
        if ($di->has(JwtProvider::SERVICE_NAME)) {
            $jwt = $di->getShared(JwtProvider::SERVICE_NAME);

            // 1. Bearer token in Authorization header (AJAX requests).
            if ($di->has('request')) {
                $role = $jwt->extractRoleFromHeader($di->getShared('request')->getHeader('Authorization'));
                if (!empty($role)) {
                    return $role;
                }
            }

            // 2. refreshToken cookie -> Redis lookup (browser page loads). extractRoleFromRefreshToken()
            //    swallows its own errors and returns null on a Redis outage (see core JwtProvider),
            //    so an infrastructure failure here yields null, not an exception — this path cannot
            //    be made fail-closed on Redis from the module side, it degrades to the session
            //    fallback below exactly as core's own SecurityPlugin does. The only throw this catch
            //    guards is cookie decryption in getValue() (rotated crypt key / tampered cookie),
            //    which core treats as "not authenticated" and is benign here.
            if ($di->has('cookies')) {
                try {
                    $cookies = $di->getShared('cookies');
                    if ($cookies->has('refreshToken')) {
                        $refreshToken = $cookies->get('refreshToken')->getValue();
                        if (!empty($refreshToken)) {
                            $role = $jwt->extractRoleFromRefreshToken($refreshToken);
                            if (!empty($role)) {
                                return $role;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    unset($e);
                }
            }
        }

        // 3. Legacy fallback: older cores stored the role in the PHP session.
        if ($di->has(SessionProvider::SERVICE_NAME)) {
            $session = $di->getShared(SessionProvider::SERVICE_NAME)->get(SessionController::SESSION_ID);
            if (is_array($session) && !empty($session[SessionController::ROLE])) {
                return $session[SessionController::ROLE];
            }
        }

        return null;
    }
}
