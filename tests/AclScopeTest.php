<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Lib/AclScope.php';

use Modules\ModuleExtendedCDRs\Lib\AclScope;

function checkScope($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

// Literal shapes produced by ModuleUsersUI Lib/UsersUICDRFilter::applyCDRFilterRules().
$list = ['bind' => ['filteredExtensions' => ['202', '203']]];
$selected = $list + ['conditions' => '(src_num IN ({filteredExtensions:array}) OR dst_num IN ({filteredExtensions:array}))'];
$outgoing = $list + ['conditions' => 'src_num IN ({filteredExtensions:array})'];
$except = $list + ['conditions' => '(src_num NOT IN ({filteredExtensions:array}) AND dst_num NOT IN ({filteredExtensions:array}))'];
$denyAll = ['conditions' => '1=0'];

// No restriction: raw() must stay [] so the daily statistics cache keeps working for admins.
foreach ([[], ['conditions' => ''], ['conditions' => '1=1', 'bind' => []], ['conditions' => '  ', 'bind' => ['x' => 1]]] as $raw) {
    $scope = AclScope::fromHookResult($raw);
    checkScope(AclScope::MODE_NONE, $scope->mode(), 'No restriction ' . json_encode($raw));
    checkScope([], $scope->raw(), 'No restriction keeps raw() empty');
    checkScope([], $scope->staffFilter(), 'No restriction shows every employee');
    checkScope(['conditions' => 'a=:a:', 'bind' => ['a' => 1]], $scope->applyTo(['conditions' => 'a=:a:', 'bind' => ['a' => 1]]), 'No restriction leaves queries alone');
    checkScope(false, $scope->deniesEverything(), 'No restriction is not deny-all');
}

$scope = AclScope::fromHookResult($selected);
checkScope(AclScope::MODE_ALLOW, $scope->mode(), 'selected');
checkScope(['202', '203'], $scope->allowedNumbers(), 'selected numbers');
checkScope(['conditions' => 'number IN ({aclNumbers:array})', 'bind' => ['aclNumbers' => ['202', '203']]], $scope->staffFilter(), 'selected staff');

$scope = AclScope::fromHookResult($outgoing);
checkScope(AclScope::MODE_ALLOW, $scope->mode(), 'outgoing-selected');

$scope = AclScope::fromHookResult($except);
checkScope(AclScope::MODE_DENY_LIST, $scope->mode(), 'not-selected');
checkScope([], $scope->allowedNumbers(), 'Excluded employees are never an allow-list');
checkScope(['conditions' => 'number NOT IN ({aclNumbers:array})', 'bind' => ['aclNumbers' => ['202', '203']]], $scope->staffFilter(), 'not-selected staff');
checkScope(false, $scope->deniesEverything(), 'not-selected is not deny-all');

$scope = AclScope::fromHookResult($denyAll);
checkScope(AclScope::MODE_DENY, $scope->mode(), '1=0');
checkScope(true, $scope->deniesEverything(), '1=0 denies everything');
checkScope(['conditions' => '1=0'], $scope->staffFilter(), '1=0 hides every employee');
checkScope(['conditions' => '1=0', 'bind' => []], $scope->raw(), '1=0 raw keeps the condition');

// Unknown shapes are restrictive: records obey the raw condition, employees are hidden, no banner.
$scope = AclScope::fromHookResult(['conditions' => 'src_num = :me:', 'bind' => ['me' => '204']]);
checkScope(AclScope::MODE_DENY, $scope->mode(), 'Unknown condition');
checkScope(false, $scope->deniesEverything(), 'Unknown condition is not shown as deny-all');
checkScope(['conditions' => '1=0'], $scope->staffFilter(), 'Unknown condition hides employees');
$scope = AclScope::fromHookResult(['conditions' => 'src_num = :me:', 'bind' => ['me' => '204', 'filteredExtensions' => ['204']]]);
checkScope(AclScope::MODE_DENY, $scope->mode(), 'List without the placeholder is not trusted as allow-list');

// Query merge: old conditions first, ACL appended, bind merged.
$scope = AclScope::fromHookResult($selected);
$merged = $scope->applyTo(['conditions' => 'linkedid = :ids:', 'bind' => ['ids' => 'call1']]);
checkScope('(linkedid = :ids:) AND ((src_num IN ({filteredExtensions:array}) OR dst_num IN ({filteredExtensions:array})))', $merged['conditions'], 'Merged conditions');
checkScope(['ids' => 'call1', 'filteredExtensions' => ['202', '203']], $merged['bind'], 'Merged bind');
checkScope('(1=1) AND (1=0)', AclScope::fromHookResult($denyAll)->applyTo([])['conditions'], 'Deny-all on an empty query');

$staff = AclScope::fromHookResult($except)->applyToStaffQuery(["type = 'SIP'", 'order' => 'number']);
checkScope("(type = 'SIP') AND number NOT IN ({aclNumbers:array})", $staff[0], 'Staff query condition');
checkScope(['aclNumbers' => ['202', '203']], $staff['bind'], 'Staff query bind');
checkScope(["type = 'SIP'"], AclScope::none()->applyToStaffQuery(["type = 'SIP'"]), 'Staff query without restriction');

echo "AclScopeTest: OK (all ModuleUsersUI shapes, unknown shapes, merges)\n";
