-- =============================================================================
-- ksf_FA_RBAC self-contained security area grants
-- =============================================================================
-- Computed by AreaGrantInstaller on RBAC module activation from declared
-- install_access() areas and the FA remapping formula. Never writes to
-- 0_security_roles or any other native FA ACL table.
-- =============================================================================

CREATE TABLE IF NOT EXISTS `0_rbac_area_grants` (
    `id`             INT(11) UNSIGNED    NOT NULL AUTO_INCREMENT,
    `role_id`        INT(11)             NOT NULL,
    `area_value`     BIGINT(20) UNSIGNED NOT NULL,
    `module_name`    VARCHAR(64)         NOT NULL DEFAULT '',
    `security_name`  VARCHAR(64)         NOT NULL DEFAULT '',
    `section_code`   INT(11)             NOT NULL DEFAULT '0',
    `access_code`    INT(11)             NOT NULL DEFAULT '0',
    `calculated_at`  DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `role_area` (`role_id`, `area_value`),
    KEY `module_name` (`module_name`),
    KEY `security_name` (`security_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
