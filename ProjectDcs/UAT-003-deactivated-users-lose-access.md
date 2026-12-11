# UAT-003 — Deactivated users lose access

@BABOK Related: UAT-003, UC-001, BR-001, FR-001-003

| | |
|---|---|
| ID | UAT-003 |
| Status | Draft — not executed |
| Module | ksf_FA_RBAC |
| Environment | FA 2.4.19 + ksf_FA_RBAC, MySQL |

## Use Cases

- `ksf_FA_RBAC/ProjectDcs/UC-001-Add_Access_Rule.md`

## Test Cases

### UAT-003-001-deactivated

**Given** a deactivated user,
**When** an access-level query runs,
**Then** no effective teams/grants are returned.

## Relationships

**Parent:** `ksf_FA_RBAC/ProjectDcs/UC-001-Add_Access_Rule.md`
**Requirements covered:** BR-001, FR-001-003
**Tests:** _none_
