<?php

declare(strict_types=1);

/**
 * RBAC area grant rebuild endpoint.
 *
 * Invokes AreaGrantInstaller::rebuild() inside a normal authenticated FA
 * session. Never writes to native FA ACL tables.
 *
 * @package KsfFA_RBAC
 * @since 1.0.0
 */

$page_security = 'SA_SYSTEM_ADMIN_EDIT';
$path_to_root = '../../..';

chdir(__DIR__);

include_once($path_to_root . '/includes/session.inc');
add_access_extensions();

require_once __DIR__ . '/../src/Ksfraser/FrontAccounting/Rbac/Installer/AreaGrantInstaller.php';

$count = \Ksfraser\FrontAccounting\Rbac\Installer\AreaGrantInstaller::rebuild();
echo 'RBAC area grants rebuilt: ' . $count . "\n";
