# PharmaFlow — Design Decisions

## Phase 1

### 2026-11-17 — Admin UI: PharmaLy Next.js template
**Decision**: Use the PharmaLy Next.js template in `/admin`, as defined in
`AGENTS.md`.  
**Status**: The template files have not been added yet. Login and catalog API
integration will follow after the owner supplies those files.

### 2026-11-17 — Auth library: spatie/laravel-permission
**Decision**: Use spatie/laravel-permission for roles and permissions.  
**Reason**: Industry standard for Laravel RBAC; well-tested and maintained.  
**Roles**: Admin, Manager, Pharmacist, Cashier, Delivery.

### 2026-11-17 — Auth mechanism: Sanctum SPA sessions and API tokens
**Decision**: Use Sanctum cookie/session authentication for the stateful browser
admin and bearer tokens for non-stateful API clients.  
**Reason**: The admin is a browser SPA. Local development uses a Next.js
same-origin rewrite because `localhost` cannot share a cookie domain with
`.test` hosts.

### 2026-11-17 — Money format: DECIMAL(12,2)
**Decision**: Store all money as DECIMAL(12,2) in BDT.  
**Reason**: AGENTS.md says "never float". Avoids floating-point rounding errors.

### 2026-11-17 — Timestamps
**Decision**: All timestamps stored UTC in DB; displayed in Asia/Dhaka in the UI.  
**How**: JS Intl.DateTimeFormat with Asia/Dhaka for display.

### 2026-11-17 — Stock principle: FEFO
**Decision**: Always sell from the batch with the earliest expiry date first.  
**Enforcement**: BatchSelector service class (Phase 2).

### 2026-11-17 — Prescription images storage
**Decision**: Stored in storage/app/private/prescriptions/ (not public), with
access logged.

### 2026-11-17 — Categories: self-referential
**Decision**: categories table has nullable parent_id FK to itself, allowing sub-categories.

### 2026-11-17 — API versioning
**Decision**: All routes under /api/ prefix. No versioning in Phase 1.

### 2026-11-17 — Local development: Windows and Laragon
**Decision**: Develop and run the project on the Windows workstation using
Laragon. Use PHP 8.3, MySQL 8, and Redis. The API is served as
`http://pms-api.test`, WordPress as `http://pms-store.test`, and the Next.js
admin development server at `http://localhost:3000`.  
**Reason**: This is the owner's current development environment; Docker and a
Linux server are not prerequisites.

### 2026-11-17 — Optional Docker deployment
**Decision**: Keep `/docker` as optional Compose/nginx configuration for a
possible deployment environment. It is not the local development workflow and
must not be required to build or test features.

### 2026-11-17 — Local Sanctum SPA authentication
**Decision**: Enable Sanctum's stateful API middleware and use session-cookie
authentication for the browser admin. Set stateful domains for the local
origins and allow credentialed CORS from the admin and storefront origins.
Because `localhost` and `.test` cannot share a cookie domain, the admin uses a
same-origin Next.js rewrite/proxy to the API; keep `SESSION_DOMAIN` unset
(`null`) so cookies are scoped to the browser-facing host.

### 2026-11-17 — Package migration compatibility
**Decision**: Keep Sanctum and Spatie permission migrations checked into the
application, but match the migration stubs shipped with the locked package
versions. Sanctum 4.4.0 defines token names as text and indexes `expires_at`;
Spatie Permission 6.25.0 uses configured table/column names and composite pivot
keys.
