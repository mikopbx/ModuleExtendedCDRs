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

use MikoPBX\Common\Providers\PBXConfModulesProvider;
use MikoPBX\Modules\Config\CDRConfigInterface;
use MikoPBX\Modules\PbxExtensionUtils;

/**
 * ACL of the owner of a saved report variant, for reports built without a web request
 * (bin/report2email.php runs from cron in CLI, where no user and therefore no ACL exists).
 */
final class ReportOwnerAcl
{
    /**
     * @param int $userId ReportSettings.userID: m_Users.id of a ModuleUsersUI user, 0 for administrators
     *                    and for variants saved before owners were recorded.
     * @return array|null Hook result to pass to new GetReport($acl) ([] = no restriction),
     *                    or null when the owner can no longer be resolved and the report must not be sent.
     */
    public static function resolve(int $userId): ?array
    {
        if ($userId <= 0) {
            return [];
        }
        $credentialsClass = 'Modules\\ModuleUsersUI\\Models\\UsersCredentials';
        $constantsClass = 'Modules\\ModuleUsersUI\\Lib\\Constants';
        if (!PbxExtensionUtils::isEnabled('ModuleUsersUI') || !class_exists($credentialsClass) || !class_exists($constantsClass)) {
            // Without ModuleUsersUI there are no restricted users.
            return [];
        }
        $credentials = $credentialsClass::findFirst([
            'user_id = :userId: AND enabled = :enabled:',
            'bind' => ['userId' => $userId, 'enabled' => '1'],
        ]);
        if (!$credentials || (string)$credentials->user_access_group_id === '') {
            return null;
        }
        $acl = [];
        PBXConfModulesProvider::hookModulesMethod(
            CDRConfigInterface::APPLY_ACL_FILTERS_TO_CDR_QUERY,
            [&$acl, ['role' => constant($constantsClass . '::MODULE_ROLE_PREFIX') . $credentials->user_access_group_id]]
        );
        return $acl;
    }
}
