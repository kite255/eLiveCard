# Normal Admin

Create a Normal Admin from the Super Admin's Restricted Staff > Administrators page. Select Admin as the account type. The new role (`platform_admin`) starts with no operational grants or staff-management access and uses the restricted workspace at /staff/login.

- Super Admin grants individual features for particular events or contribution campaigns through Manage own permissions.
- Staff management is optional. Enable it separately, then define explicit resource/feature delegation limits. An Admin may create and manage only their own restricted staff accounts; not peers, Super Admins, or User Administrators. Operational permissions do not imply delegation, and delegation does not imply operational access.
- Disabling staff management prevents administrative actions but preserves prior grants. Revoking a delegation limit also revokes grants that administrator issued under it.
- Order quantity and pricing/discount are separate read permissions. Billing summary includes quantity, agreed amount, receipts and outstanding balance; payment recording and payment history remain separate. Company-wide billing, pricing changes and order creation remain Super Admin only. Pricing and quantity together can reveal an approximate order value.
- The existing legacy Filament roles are unchanged. New accounts use the restricted workspace, not the legacy panels.
- Keep RESTRICTED_STAFF_WORKSPACE_ENABLED disabled until staging migration and permission regression testing are complete. Unsupported operations are not assignable.
