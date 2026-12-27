<?php
/**
 * KSF FrontAccounting RBAC Module Hooks
 *
 * Integrates the ksfraser/rbac library with FA's user authentication system.
 *
 * @package KsfFA_RBAC
 * @version 1.0.0
 */

define('SS_ksf_FA_RBAC', 126 << 8);

// ---------------------------------------------------------------------------
// Ensure Composer autoloader is loaded before the class definition so that
// trait dependencies (HookQueryProviderTrait) are available at class-load time.
// ---------------------------------------------------------------------------
$rbacAutoload = dirname(__FILE__) . '/vendor/autoload.php';
if (file_exists($rbacAutoload)) {
    require_once $rbacAutoload;
}

// Shared utility: ensure Composer dependencies are installed (runs once).
$composerDepsPath = dirname(__DIR__) . '/ksf_FA_Common/src/Utils/ComposerDependencies.php';
if (file_exists($composerDepsPath)) {
    require_once $composerDepsPath;
    \ksfraser\FrontAccounting\Common\Utils\ComposerDependencies::ensure(__DIR__);
}

class hooks_ksf_FA_RBAC extends hooks {
    use \Ksfraser\Traits\HookQueryProviderTrait;

    var $module_name = 'ksf_FA_RBAC';
    var $version = '1.0.0';

    /**
     * Constructor.
     *
     * Provisioning is deferred to pre_header(): the hooks class is
     * instantiated during session bootstrap before the company DB
     * connection and TB_PREF are available.
     *
     * @since 1.0.0
     */
    function __construct() {
    }

    /**
     * Lazy-provision the current user once the session and DB are ready.
     *
     * Invoked by FA before the page header is rendered on every request
     * after login.
     *
     * @param array $fun_args Reserved
     *
     * @since 1.0.0
     */
    function pre_header($fun_args = null) {
        $this->provisionCurrentUser();
    }

    /**
     * Ensure Composer dependencies are installed/autoloadable.
     *
     * Autoloads the module vendor autoloader and runs the shared
     * ComposerDependencies::ensure() helper (from ksf_FA_Common) when
     * present. Idempotent.
     *
     * @return void
     *
     * @since 1.0.0
     */
    private function _ensureComposerDependencies(): void {
        $autoload = dirname(__FILE__) . '/vendor/autoload.php';
        if (file_exists($autoload)) {
            require_once $autoload;
        }
        $composerDepsPath = dirname(__DIR__) . '/ksf_FA_Common/src/Utils/ComposerDependencies.php';
        if (file_exists($composerDepsPath)) {
            require_once $composerDepsPath;
            \ksfraser\FrontAccounting\Common\Utils\ComposerDependencies::ensure(dirname(__FILE__));
        }
    }

    /**
     * Activate the RBAC module: create tables and seed initial data.
     *
     * @param string $company
     * @param bool   $check_only
     * @return bool|array
     *
     * @since 1.0.0
     */
    function activate_extension($company, $check_only = true) {
        if (file_exists(dirname(__FILE__) . '/sql/install.sql')) {
            $updates = array(
                'install.sql'           => array($this->module_name),
                'retag_contact_types.sql' => array('ksf_contact_types'),
                'rbac_area_grants.sql'  => array('rbac_area_grants', 'role_id'),
            );
            $ok = $this->update_databases($company, $updates, $check_only);
        } else {
            $ok = true;
        }

        if (!$check_only && $ok) {
            $this->rebuildAreaGrants();
            $this->register_contact_types();
        }

        return $ok;
    }

    /**
     * Rebuild self-contained area grants on installation (no native ACL writes).
     *
     * @return void
     *
     * @since 1.0.0
     */
    private function rebuildAreaGrants(): void {
        $installer = dirname(__FILE__) . '/src/Ksfraser/FrontAccounting/Rbac/Installer/AreaGrantInstaller.php';
        if (!class_exists('\\Ksfraser\\FrontAccounting\\Rbac\\Installer\\AreaGrantInstaller')) {
            if (!file_exists($installer)) {
                return;
            }
            require_once $installer;
        }

        try {
            $count = \Ksfraser\FrontAccounting\Rbac\Installer\AreaGrantInstaller::rebuild();
            if (function_exists('hook_invoke_all')) {
                $payload = array(
                    'module'  => $this->module_name,
                    'level'   => 'info',
                    'message' => 'RBAC area grants rebuilt',
                    'context' => array('grants' => $count),
                );
                hook_invoke_all('ksf_log', $payload);
            }
        } catch (\Exception $e) {
            return;
        }
    }

    /**
     * Respond to rbac_has_area queries from other modules using self-contained grants.
     *
     * @param array &$data { role_id: int, area_value: int }
     * @param array|null $opts Reserved
     * @return bool|null
     *
     * @since 1.0.0
     */
    function rbac_has_area(&$data, $opts = null) {
        $roleId = isset($data['role_id']) ? (int) $data['role_id'] : 0;
        $areaValue = isset($data['area_value']) ? (int) $data['area_value'] : 0;
        if ($roleId <= 0 || $areaValue <= 0) {
            return null;
        }
        $installer = dirname(__FILE__) . '/src/Ksfraser/FrontAccounting/Rbac/Installer/AreaGrantInstaller.php';
        if (!class_exists('\\Ksfraser\\FrontAccounting\\Rbac\\Installer\\AreaGrantInstaller')) {
            if (!file_exists($installer)) {
                return null;
            }
            require_once $installer;
        }
        return \Ksfraser\FrontAccounting\Rbac\Installer\AreaGrantInstaller::hasGrant($roleId, $areaValue);
    }

    /**
     * Register the contact types owned by this module (idempotent).
     *
     * @since 1.1.0
     */
    private function register_contact_types() {
        $autoload = dirname(__FILE__) . '/vendor/autoload.php';
        if (file_exists($autoload)) {
            require_once $autoload;
        }
        if (!class_exists('\\ksfraser\\FrontAccounting\\Common\\ContactType\\ContactTypeRegistry')) {
            return;
        }

        \ksfraser\FrontAccounting\Common\ContactType\ContactTypeRegistry::registerTypes(array(
            new \ksfraser\FrontAccounting\Common\ContactType\ContactType(
                'fa_user', 'FA User', $this->module_name,
                'FrontAccounting RBAC user account'
            ),
        ));
    }

    function deactivate_extension($company, $check_only = true) {
        if (!$check_only
            && class_exists('\\ksfraser\\FrontAccounting\\Common\\ContactType\\ContactTypeRegistry')) {
            \ksfraser\FrontAccounting\Common\ContactType\ContactTypeRegistry::unregisterModule($this->module_name);
        }

        return true;
    }

    /**
     * Lazy-provision the current user into the person registry and RBAC system.
     *
     * Reads from the FA session after login.  Creates or updates the
     * crm_persons/crm_contacts rows and initializes the {userId}_individual
     * team if not already provisioned.  Idempotent — re-running is a no-op.
     *
     * @return void
     *
     * @since 1.0.0
     */
    private function provisionCurrentUser() {
        global $db;

        if (!is_object($db)) {
            return;
        }

        if (!isset($_SESSION['wa_current_user']->user)) {
            return;
        }

        $user = $_SESSION['wa_current_user'];
        if (!isset($user->user, $user->loginname, $user->name, $user->email)) {
            return;
        }

        try {
            $provisionerFile = dirname(__FILE__) . '/src/Ksfraser/FrontAccounting/Rbac/Provisioner/UserProvisioner.php';

            if (!class_exists('Ksfraser\FrontAccounting\Rbac\Provisioner\UserProvisioner')) {
                if (!file_exists($provisionerFile)) {
                    return;
                }
                require_once $provisionerFile;
            }

            $dbAdapter   = new \ksfraser\CommonDb\Adapter\FaDbAdapter(TB_PREF);
            $provisioner = new \Ksfraser\FrontAccounting\Rbac\Provisioner\UserProvisioner($dbAdapter);

            $provisioner->provision(
                (int) $user->user,
                (string) $user->loginname,
                (string) $user->name,
                (string) $user->email
            );

            $this->emitUserProvisioned((int) $user->user, (string) $user->email);
        } catch (\Exception $e) {
            if (function_exists('hook_invoke_all')) {
                $payload = [
                    'module' => $this->module_name,
                    'level' => 'error',
                    'message' => 'RBAC user provisioning failed: ' . $e->getMessage(),
                ];
                hook_invoke_all('ksf_log', $payload);
            }
        }
    }

    /**
     * Emit user_provisioned hook for GPG key management.
     *
     * @param int $userId
     * @param string $email
     * @return void
     *
     * @since 1.5.0
     */
    private function emitUserProvisioned(int $userId, string $email): void
    {
        $data = [
            'entity_type' => 'user',
            'entity_id' => (string) $userId,
            'email' => $email,
            'user_id' => $userId,
        ];

        hook_invoke_all('user_provisioned', $data);
    }

    /**
     * Emit user_updated hook when user details change.
     *
     * @param int $userId
     * @param array $changes
     * @return void
     *
     * @since 1.5.0
     */
    public function emitUserUpdated(int $userId, array $changes = []): void
    {
        $data = [
            'entity_type' => 'user',
            'entity_id' => (string) $userId,
            'user_id' => $userId,
            'changes' => $changes,
        ];

        hook_invoke_all('user_updated', $data);
    }

    /**
     * Emit user_deactivated hook when user is deactivated.
     *
     * @param int $userId
     * @return void
     *
     * @since 1.5.0
     */
    public function emitUserDeactivated(int $userId): void
    {
        $data = [
            'entity_type' => 'user',
            'entity_id' => (string) $userId,
            'user_id' => $userId,
        ];

        hook_invoke_all('user_deactivated', $data);
    }

    // =======================================================================
    // KSF Query Hook System — Advertised values
    //
    // Modules call hook_invoke_first('ksf_get_value', $key) to read
    // RBAC configuration without a direct dependency on this module.
    // NOTE: Always pass a variable — FA declares &$data (by reference).
    //
    // ksf_get_value(), ksf_get_values(), ksf_set_value() are provided by
    // HookQueryProviderTrait (Ksfraser\Traits).
    // =======================================================================

    /**
     * Return all values this module advertises via the query hook system.
     *
     * @return array<string, mixed>
     *
     * @since 1.0.0
     */
    protected function _getAdvertisedValues(): array
    {
        return array(
            // Metadata
            'rbac.hooks_version'            => '2.0',
            'rbac.module_version'           => $this->version,

            // Provisioning status (lazy — only defined once the auth hook fires)
            'rbac.person_registry_active'   => defined('TB_PREF')
                ? $this->_checkPersonRegistryTable()
                : false,

            // ContactTypeRegistry info for calendar viewable_by filter
            'rbac.contact_type_registered'  => array(
                'fa_user'     => 'user',
                'crm_contact' => 'crm_contact',
            ),

            // Supported RBAC features (for capability negotiation)
            'rbac.features'                 => array(
                'projection_ranking'    => true,
                'per_type_elevation'    => true,
                'double_gated_restore'  => true,
                'team_approver_list'    => true,
                'recursive_insert'      => true,
            ),
        );
    }

    // =======================================================================
    // AUTHORIZATION HOOK — called by other modules via hook_invoke_first()
    //
    // Other modules call:
    //   $data = ['user_id' => 5, 'action' => 'create', 'module' => 'customer',
    //            'resource_type' => 'customer', 'resource_id' => null];
    //   $allowed = hook_invoke_first('authorize', $data);
    //   if ($allowed === false) { /* deny */ }
    //
    // Returns:
    //   true  — allowed
    //   false — denied
    //   null  — no opinion (module not fully loaded, or check not applicable)
    // =======================================================================

    /**
     * Authorize a user action against the RBAC system.
     *
     * Uses RbacService with voter-based authorization.
     * Falls back to legacy FaTeamRepository for backward compatibility.
     *
     * @param array &$data {
     *     @var int    $user_id       FA user ID
     *     @var string $action        'create' | 'view' | 'edit' | 'delete' | 'list' | 'export'
     *     @var string $module        Module name (e.g. 'customer', 'payment')
     *     @var string $resource_type Resource type (e.g. 'customer', 'payment')
     *     @var int    $resource_id   Optional record ID for view/edit/delete
     *     @var mixed  $resource      Optional resource object for record-level checks
     * }
     * @param array|null $opts Reserved
     * @return bool|null True=allowed, False=denied, Null=no opinion
     *
     * @since 2.0
     */
    function authorize(&$data, $opts = null)
    {
        $userId  = isset($data['user_id']) ? (int) $data['user_id'] : 0;
        $action  = isset($data['action']) ? (string) $data['action'] : '';
        $module  = isset($data['module']) ? (string) $data['module'] : '';
        $resType = isset($data['resource_type']) ? (string) $data['resource_type'] : '';
        $resId   = isset($data['resource_id']) ? (int) $data['resource_id'] : null;
        $resource = isset($data['resource']) ? $data['resource'] : null;

        if ($userId <= 0 || $action === '') {
            return null;
        }

        try {
            $this->_ensureComposerDependencies();

            $rbacService = $this->_getRbacService();
            $token = \Ksfraser\FrontAccounting\Rbac\Token\FaUserToken::fromSession();

            if ($module !== '' || $resType !== '') {
                $result = $rbacService->authorize($action, $resource, $token, [
                    'module' => $module,
                    'resource_type' => $resType,
                    'resource_id' => $resId,
                    'user_id' => $userId,
                ]);

                if ($result !== null) {
                    return $result;
                }
            }

            return null;
        } catch (\Exception $e) {
            if (function_exists('hook_invoke_all')) {
                $payload = [
                    'module' => $this->module_name,
                    'level' => 'error',
                    'message' => 'KSF RBAC: authorize check failed: ' . $e->getMessage(),
                ];
                hook_invoke_all('ksf_log', $payload);
            }
            return null;
        }
    }

    /**
     * Get the RbacService instance.
     *
     * @return \Ksfraser\FrontAccounting\Rbac\RbacService
     *
     * @since 2.0
     */
    private function _getRbacService()
    {
        static $service = null;

        if ($service === null) {
            $service = new \Ksfraser\FrontAccounting\Rbac\RbacService();

            $service->registerVoter(new \Ksfraser\FrontAccounting\Rbac\Voter\CustomerVoter());
            $service->registerVoter(new \Ksfraser\FrontAccounting\Rbac\Voter\DebtorVoter());
            $service->registerVoter(new \Ksfraser\FrontAccounting\Rbac\Voter\SupplierVoter());
            $service->registerVoter(new \Ksfraser\FrontAccounting\Rbac\Voter\StockVoter());
            $service->registerVoter(new \Ksfraser\FrontAccounting\Rbac\Voter\ManufacturingVoter());

            $service->registerModuleAcl('customer', [
                'view' => ['viewer', 'clerk', 'manager', 'admin'],
                'edit' => ['manager', 'admin'],
                'delete' => ['admin'],
                'create' => ['clerk', 'manager', 'admin'],
                'approve' => ['manager', 'admin'],
            ]);

            $service->registerModuleAcl('debtor_trans', [
                'view' => ['clerk', 'manager', 'admin', 'salesman'],
                'edit' => ['ar_clerk', 'manager', 'admin'],
                'delete' => ['manager', 'admin'],
                'approve' => ['ar_clerk', 'manager', 'admin'],
                'void' => ['manager', 'admin'],
            ]);

            $service->registerModuleAcl('supplier', [
                'view' => ['clerk', 'manager', 'admin'],
                'edit' => ['ap_clerk', 'manager', 'admin'],
                'delete' => ['manager', 'admin'],
                'approve' => ['ap_clerk', 'manager', 'admin'],
                'pay' => ['ap_clerk', 'manager', 'admin'],
            ]);

            $service->registerModuleAcl('stock', [
                'view' => ['viewer', 'clerk', 'manager', 'admin'],
                'edit' => ['clerk', 'manager', 'admin'],
                'delete' => ['manager', 'admin'],
                'transfer' => ['warehouse', 'manager', 'admin'],
            ]);

            $service->registerModuleAcl('manufacturing', [
                'view' => ['viewer', 'clerk', 'manager', 'admin'],
                'edit' => ['clerk', 'manager', 'admin'],
                'release' => ['warehouse', 'manager', 'admin'],
                'close' => ['manager', 'admin'],
            ]);
        }

        return $service;
    }

    // =======================================================================
    // FILTER RECORD LIST HOOK — called by list queries
    //
    // Modules call:
    //   $data = ['user_id' => 5, 'module' => 'customer', 'action' => 'list',
    //            'sql' => "SELECT * FROM debtor_master WHERE 1=1"];
    //   hook_invoke_all('filterRecordList', $data);
    //   $sql = $data['sql'];
    //
    // Returns modified SQL with WHERE clauses applied
    // =======================================================================

    /**
     * Filter a record list based on user access.
     *
     * @param array &$data {
     *     @var int    $user_id
     *     @var string $module
     *     @var string $action
     *     @var string $sql
     *     @var array  $params
     * }
     * @param array|null $opts
     * @return array|null
     *
     * @since 2.0
     */
    function filterRecordList(&$data, $opts = null)
    {
        $userId  = isset($data['user_id']) ? (int) $data['user_id'] : 0;
        $module  = isset($data['module']) ? (string) $data['module'] : '';
        $action  = isset($data['action']) ? (string) $data['action'] : 'list';

        if ($userId <= 0 || $module === '') {
            return null;
        }

        try {
            $this->_ensureComposerDependencies();

            $rbacService = $this->_getRbacService();
            $token = \Ksfraser\FrontAccounting\Rbac\Token\FaUserToken::fromSession();

            $acl = $rbacService->getModuleAcl($module);

            if (empty($acl)) {
                return null;
            }

            if (!isset($acl[$action])) {
                $action = 'list';
            }

            if (!isset($acl[$action])) {
                return null;
            }

            $allowedRoles = $acl[$action];

            if (!$token->hasAnyRole($allowedRoles)) {
                if ($token->hasRole('salesman')) {
                    $data['sql'] = $this->_addSalesmanFilter($data['sql'], $module);
                } else {
                    $data['sql'] .= " AND 1=0";
                }
            }

            return null;
        } catch (\Exception $e) {
            if (function_exists('hook_invoke_all')) {
                $payload = [
                    'module' => $this->module_name,
                    'level' => 'error',
                    'message' => 'KSF RBAC: filterRecordList failed: ' . $e->getMessage(),
                ];
                hook_invoke_all('ksf_log', $payload);
            }
            return null;
        }
    }

    /**
     * Add salesman-based filter to SQL.
     *
     * @param string $sql
     * @param string $module
     * @return string
     *
     * @since 2.0
     */
    private function _addSalesmanFilter(string $sql, string $module): string
    {
        $salesman = $_SESSION['wa_current_user']->salesman ?? '';

        if (empty($salesman)) {
            return $sql . " AND 1=0";
        }

        switch ($module) {
            case 'customer':
            case 'debtor_trans':
                if (strpos($sql, 'cust_branch') !== false) {
                    return $sql . " AND cust_branch.salesman = " . db_escape($salesman);
                }
                return $sql . " AND EXISTS (SELECT 1 FROM " . TB_PREF . "cust_branch cb WHERE cb.debtor_no = debtor_master.debtor_no AND cb.salesman = " . db_escape($salesman) . ")";

            default:
                return $sql;
        }
    }

    /**
     * Quick check whether the person registry tables have been provisioned.
     *
     * @return bool
     *
     * @since 1.0.0
     */
    private function _checkPersonRegistryTable()
    {
        global $db;

        if (!$db) {
            return false;
        }

        $table = TB_PREF . 'crm_categories';
        $result = db_query("SHOW TABLES LIKE '" . $table . "'", __FUNCTION__);
        return db_num_rows($result) > 0;
    }

}
