# Requirement 07 — Authentication & Authorization

Identity owns staff sessions and roles. Each resource module owns its access rules. See the [Week 6 mapping and acceptance examples](../implementation/week-06-security-import-export.md).

## Roles

- ADMIN
- MANAGER
- RECEPTIONIST
- MECHANIC

## Authorization matrix

| Action | Admin | Manager | Receptionist | Mechanic |
|---|---:|---:|---:|---:|
| View all work orders | Yes | Yes | Yes | Assigned only |
| Create booking | Yes | Yes | Yes | No |
| Assign mechanic | Yes | Yes | Yes | No |
| Approve work order | Yes | Yes | No | No |
| Start assigned work | Yes | Yes | No | Assigned only |
| Complete repair work | Yes | Yes | No | Assigned only |
| Manage users | Yes | No | No | No |

## Functions

- `RegisterUser`
- `AuthenticateUser`
- `RefreshToken` (if token design requires it)
- `RevokeSessionOrToken`
- `GetCurrentUser`
- `CanViewWorkOrder`
- `CanAssignMechanic`
- `CanApproveWorkOrder`
- `CanCompleteWorkOrder`
- `RecordAuditEntry`

## Comparison

- Symfony Security firewall, user provider, access control and Voter.
- Laravel authentication middleware, user provider, Policy and Gate.
- Use the same token/session approach in both applications for fair comparison.

## Tests

- Unauthenticated access is rejected.
- Role permissions match matrix.
- Mechanic can only access assigned work orders.
- Direct API calls cannot bypass authorization.
- Token/session revocation follows documented semantics.
- Sensitive fields are not leaked.
