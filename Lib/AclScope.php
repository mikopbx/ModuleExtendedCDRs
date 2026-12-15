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
 * Normalized result of the APPLY_ACL_FILTERS_TO_CDR_QUERY hook.
 *
 * The hook returns free-form Phalcon query parameters. ModuleUsersUI produces one of:
 *  - nothing                         — no restriction (filter disabled, full access, admin);
 *  - "(src_num IN (...) OR dst_num IN (...))" + bind.filteredExtensions — only the listed employees;
 *  - "src_num IN (...)"              + bind.filteredExtensions — only outgoing of the listed employees;
 *  - "(src_num NOT IN (...) AND dst_num NOT IN (...))" + bind.filteredExtensions — everybody except the list;
 *  - "1=0"                           — "selected" mode with an empty list: nothing at all.
 *
 * Callers must not treat bind.filteredExtensions as an allow-list without knowing which of these
 * shapes they got: for the exclusion mode it is the list of hidden employees. This class tells them.
 * Anything unrecognized is handled restrictively: records still obey the raw conditions, the
 * employee list is hidden. Nothing here ever widens access compared to the raw hook result.
 */
class AclScope
{
    public const MODE_NONE = 'none';
    public const MODE_ALLOW = 'allow';
    public const MODE_DENY_LIST = 'deny_list';
    public const MODE_DENY = 'deny';

    private string $mode;
    private array $raw;
    /** @var string[] */
    private array $numbers;
    private bool $deniesEverything;

    private function __construct(string $mode, array $raw, array $numbers, bool $deniesEverything)
    {
        $this->mode = $mode;
        $this->raw = $raw;
        $this->numbers = $numbers;
        $this->deniesEverything = $deniesEverything;
    }

    /** No restriction. */
    public static function none(): self
    {
        return new self(self::MODE_NONE, [], [], false);
    }

    /**
     * Classifies the parameters written by the hook.
     *
     * @param array $raw Parameters after the hook ran on an empty array.
     */
    public static function fromHookResult(array $raw): self
    {
        $conditions = trim((string)($raw['conditions'] ?? ''));
        if ($conditions === '' || self::isConstant($conditions, true)) {
            // Keep raw() strictly empty: ConnectorDB::canUseDailyStatsCache() requires it.
            return self::none();
        }
        $numbers = $raw['bind']['filteredExtensions'] ?? [];
        $numbers = is_array($numbers) ? array_values(array_unique(array_map('strval', $numbers))) : [];
        $normalized = ['conditions' => $conditions, 'bind' => is_array($raw['bind'] ?? null) ? $raw['bind'] : []];

        if (empty($numbers) || strpos($conditions, '{filteredExtensions:array}') === false) {
            return new self(self::MODE_DENY, $normalized, [], self::isConstant($conditions, false));
        }
        if (preg_match('/\bsrc_num\s+NOT\s+IN\s*\(\s*\{filteredExtensions:array\}/i', $conditions) === 1) {
            return new self(self::MODE_DENY_LIST, $normalized, $numbers, false);
        }
        return new self(self::MODE_ALLOW, $normalized, $numbers, false);
    }

    /**
     * Runs the hook once for the current web/REST request.
     * CLI callers (workers, cron reports) have no user and therefore no restriction.
     *
     * @param array $aclContext Context from AclContext::fromWebSession().
     */
    public static function resolveWeb(array $aclContext): self
    {
        if (php_sapi_name() === 'cli') {
            return self::none();
        }
        $raw = [];
        \MikoPBX\Common\Providers\PBXConfModulesProvider::hookModulesMethod(
            \MikoPBX\Modules\Config\CDRConfigInterface::APPLY_ACL_FILTERS_TO_CDR_QUERY,
            [&$raw, $aclContext]
        );
        return self::fromHookResult($raw);
    }

    public function mode(): string
    {
        return $this->mode;
    }

    /** Hook parameters as the CDR query layer expects them; [] when there is no restriction. */
    public function raw(): array
    {
        return $this->raw;
    }

    /** True when the user may not see a single call (e.g. "selected" mode with an empty list). */
    public function deniesEverything(): bool
    {
        return $this->deniesEverything;
    }

    /** Employees the user is limited to; empty unless the mode is ALLOW. */
    public function allowedNumbers(): array
    {
        return $this->mode === self::MODE_ALLOW ? $this->numbers : [];
    }

    /**
     * Adds the ACL restriction to Phalcon query parameters.
     */
    public function applyTo(array $parameters): array
    {
        if ($this->mode === self::MODE_NONE) {
            return $parameters;
        }
        $old = trim((string)($parameters['conditions'] ?? ''));
        $parameters['conditions'] = '(' . ($old === '' ? '1=1' : $old) . ') AND (' . $this->raw['conditions'] . ')';
        $parameters['bind'] = array_merge($parameters['bind'] ?? [], $this->raw['bind']);
        return $parameters;
    }

    /**
     * Restriction for the employee list (Extensions::find): condition + bind, or [] for "everybody".
     *
     * @return array{conditions?:string,bind?:array}
     */
    public function staffFilter(): array
    {
        switch ($this->mode) {
            case self::MODE_ALLOW:
                return ['conditions' => 'number IN ({aclNumbers:array})', 'bind' => ['aclNumbers' => $this->numbers]];
            case self::MODE_DENY_LIST:
                return ['conditions' => 'number NOT IN ({aclNumbers:array})', 'bind' => ['aclNumbers' => $this->numbers]];
            case self::MODE_DENY:
                return ['conditions' => '1=0'];
            default:
                return [];
        }
    }

    /**
     * Merges staffFilter() into Phalcon find() parameters whose condition is at index 0.
     */
    public function applyToStaffQuery(array $parameters): array
    {
        $filter = $this->staffFilter();
        if (empty($filter)) {
            return $parameters;
        }
        $parameters[0] = '(' . $parameters[0] . ') AND ' . $filter['conditions'];
        $parameters['bind'] = array_merge($parameters['bind'] ?? [], $filter['bind'] ?? []);
        return $parameters;
    }

    private static function isConstant(string $conditions, bool $value): bool
    {
        $pattern = $value ? '/^\(?\s*1\s*=\s*1\s*\)?$/' : '/^\(?\s*(?:1\s*=\s*0|0\s*=\s*1|0)\s*\)?$/';
        return preg_match($pattern, $conditions) === 1;
    }
}
