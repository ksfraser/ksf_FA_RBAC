<?php

declare(strict_types=1);

namespace Ksfraser\FrontAccounting\Rbac\Installer;

/**
 * AreaGrantInstaller — computes FA security area values on RBAC installation.
 *
 * Reproduces FA's ext-area remapping from add_access_extensions() in
 * includes/access_levels.inc and stores the resulting area->module mapping and
 * per-role grants in the RBAC-owned 0_rbac_area_grants table. Native FA ACL
 * tables (0_security_roles etc.) are never written to.
 *
 * PHP 7.3 compatible.
 *
 * @package KsfFA_RBAC
 * @since 1.0.0
 */
class AreaGrantInstaller
{
    /**
     * Rebuild 0_rbac_area_grants from declared access areas and current roles.
     *
     * Roles are read (never modified) so the RBAC-owned table starts with a
     * faithful snapshot; subsequent grant management is entirely self-contained.
     *
     * @return int Number of grant rows written
     *
     * @since 1.0.0
     */
    public static function rebuild(): int
    {
        global $path_to_root, $installed_extensions, $security_areas;

        if (!defined('TB_PREF') || !function_exists('db_query')) {
            return 0;
        }

        require_once $path_to_root . '/includes/hooks.inc';
        require_once $path_to_root . '/includes/access_levels.inc';

        $declared = array();

        foreach ($security_areas as $name => $area) {
            $value = (int) $area[0];
            if ($value >= 65536) {
                continue;
            }
            $declared[$value] = array(
                'module_name'   => 'core',
                'security_name' => (string) $name,
                'section_code'  => ($value >> 8) & 0xff,
                'access_code'   => $value & 0xff,
            );
        }

        foreach ((array) $installed_extensions as $extid => $ext) {
            $extid = (int) $extid;
            $dummy = null;
            $accext = hook_invoke($ext['package'], 'install_access', $dummy);
            if ($accext == null) {
                continue;
            }

            $scode = 100;
            $acode = 100;
            $extcode = $extid << 16;
            $trans = array();

            foreach ((array) $accext[1] as $code => $name) {
                $trans[$code] = $scode << 8;
                $scode++;
            }

            foreach ((array) $accext[0] as $name => $area) {
                $section = (int) $area[0] & 0xff00;
                if (isset($trans[$section])) {
                    $section = $trans[$section];
                }
                $value = $extcode | $section | ($acode++);
                $declared[$value] = array(
                    'module_name'   => (string) $ext['package'],
                    'security_name' => (string) $name,
                    'section_code'  => ($value >> 8) & 0xff,
                    'access_code'   => $value & 0xff,
                );
            }
        }

        db_query('DELETE FROM ' . TB_PREF . 'rbac_area_grants', 'Cannot clear RBAC area grants');

        $roles = db_query('SELECT id, areas FROM ' . TB_PREF . 'security_roles', 'Cannot read security roles');
        $written = 0;
        while ($role = db_fetch_assoc($roles)) {
            $roleId = (int) $role['id'];
            foreach (explode(';', (string) $role['areas']) as $raw) {
                $value = (int) trim($raw);
                if ($value <= 0 || !isset($declared[$value])) {
                    continue;
                }
                $meta = $declared[$value];
                $sql = 'INSERT IGNORE INTO ' . TB_PREF . 'rbac_area_grants'
                    . ' (role_id, area_value, module_name, security_name, section_code, access_code) VALUES ('
                    . $roleId . ', ' . $value . ', '
                    . db_escape($meta['module_name']) . ', '
                    . db_escape($meta['security_name']) . ', '
                    . (int) $meta['section_code'] . ', '
                    . (int) $meta['access_code'] . ')';
                db_query($sql, 'Cannot write RBAC area grant');
                $written++;
            }
        }

        return $written;
    }

    /**
     * Check whether a role has a self-contained RBAC grant for an area value.
     *
     * @param int $roleId
     * @param int $areaValue
     * @return bool
     *
     * @since 1.0.0
     */
    public static function hasGrant(int $roleId, int $areaValue): bool
    {
        if (!defined('TB_PREF') || !function_exists('db_query') || $roleId <= 0 || $areaValue <= 0) {
            return false;
        }
        $sql = 'SELECT 1 FROM ' . TB_PREF . 'rbac_area_grants'
            . ' WHERE role_id = ' . $roleId . ' AND area_value = ' . $areaValue . ' LIMIT 1';
        $res = db_query($sql, 'Cannot read RBAC area grants');
        return (bool) db_fetch_row($res);
    }
}
