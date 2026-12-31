# Restricted staff – phase 1 (not enabled)

The Super Admin remains separate from operational accounts. Existing roles and their authorization checks are unchanged. Phase 1 provides a permission key registry, separate event/campaign grant tables, exact-scope lookup, expiration, Super Admin-only grant/revoke primitives and a grant audit trail.

No operational account may use the new role yet. Do not add `restricted_staff` to the role dropdown or provision users with that role until phase 2+ security gates pass. Unknown keys and scopes are denied, there are no wildcard or global grants. Creation of new resources (without an existing resource ID) is intentionally deferred to an explicit separately scoped capability.

## Integration gates before enabling the role

1. Inventory admin and contribution panels, resource policies, Livewire actions (individual and bulk), controllers, direct card/download routes, gate endpoints, API routes, services and queued job execution. Locate existing broad role/ownership fallbacks.
2. Require exact action and resource scope on restricted-user requests. Deny by default, including routes that currently use authentication alone or contribution-only middleware. Never treat assignment or record ownership as blanket rights. Ensure legacy role conversions cannot recover old grants, memberships or owned-resource privileges.
3. Introduce a restricted user workspace; only list assigned events/campaigns, and expose only explicitly authorized features. Require view access deliberately where necessary; do not automatically grant finance, personal data export or message history read access.
4. Build Super Admin-only account and scoped grants management. Display direct grants, expiry, explicit revocation, audit history. Provide separate global creation authorization if approved. Disable accounts and sessions, protect the final administrator account. Consider separate operational and emergency accounts and MFA.
5. Test direct URL/action access, cross-scope IDs, nested resources, forged Livewire payloads, bulk selections, exports, legacy membership/ownership, deactivation, expiry, revocation and queued sends. Do not enable accounts until all tests pass in staging. Existing role permissions must remain compatible.
6. Review before deploying to main; roll out staging first with synthetic test users only.

No user accounts or production configuration are changed in this phase.


## Phase 2: opt-in read-only workspace

An isolated staff workspace and Super Admin account/grant management screen are available behind `RESTRICTED_STAFF_WORKSPACE_ENABLED=false` (default). No changes to ordinary user roles. Do not enable on main. The existing two Filament panels are not accessible to restricted staff, and all web routes except an exact staff allowlist are denied to that role. The standalone sign-in is at `/staff/login`; the Super Admin can use Users > Restricted Staff when enabled.

Only four implemented permissions may be assigned in this UI: event details, invitee list, campaign details and contributor list. Unimplemented permission keys are never displayed as links even if stored. Resource visibility is determined by live, unexpired grants for those exact features; no finance data or QR tokens are selected for read-only lists. Other action-specific permissions, same-interface integration, session revocation/recovery and staging verification remain outstanding. Feature flag remains off until tests and staging checks have passed.

Do not provision actual employee accounts until security review and deployment validation are complete. Staging tests must verify auth session and legacy panel isolation (including forged Livewire actions), account expiry/deactivation, direct URLs and cross-scope access.


## Billing integration (opt-in)

Three new implemented event-scoped permissions: `billing.view` (order/aggregate amounts), `billing.payments.record` (new received-payment record only), and `billing.payments.history` (payment details). The workspace renders only the individually granted links for events with orders; non-implemented keys never appear. The service independently rechecks the payment recording permission and locks the acting account during writes. Order creation, pricing, discounts, corrections/reversals and company-wide revenue remain Super Admin-only or deferred. The flag remains disabled until staging validation.
