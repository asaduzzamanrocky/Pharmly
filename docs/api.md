# PharmaFlow API Reference

Base URL: `http://pms-api.test/api`

Send `Accept: application/json` with requests. Authenticated requests use a
Sanctum session cookie for stateful browser clients or a bearer token for
non-stateful API clients. Write requests should use
`Content-Type: application/json`.

All catalog endpoints require Sanctum authentication. Unauthorized requests
return `401`; authenticated users denied by a policy receive `403`.
Validation failures return `422` with field errors.

## Authentication

### `POST /auth/login`

Request:

```json
{ "email": "admin@example.com", "password": "password123" }
```

For stateful browser requests, stores the login in the session and returns user
details, including role names:

```json
{
  "user": {
    "id": 1,
    "name": "PharmaFlow Admin",
    "email": "admin@example.com",
    "roles": ["Admin"]
  }
}
```

Non-stateful API clients receive a Sanctum bearer token alongside the same user
data. Invalid credentials return `422`.

### `POST /auth/logout`

Revokes the current access token, or logs out and invalidates the session for
stateful browser requests.

### `GET /auth/me`

Returns the authenticated user's ID, name, email, and roles.

## Catalog endpoints

Collection endpoints return Laravel's paginated response, with 25 records per
page. Use `?page=2` to select a page. Search and catalog filters are not
implemented yet.

### Medicines

| Method | Path | Action |
|---|---|---|
| GET | `/medicines` | List |
| POST | `/medicines` | Create |
| GET | `/medicines/{id}` | View |
| PUT/PATCH | `/medicines/{id}` | Update |
| DELETE | `/medicines/{id}` | Delete |

Fields: `name` (required), `generic_name`, `brand_id`, `category_id`,
`dosage_form` (required), `strength` (required), `unit_id` (required),
`barcode`, `requires_prescription` (boolean), `is_controlled` (boolean),
`mrp` (required non-negative decimal), `selling_price` (required non-negative
decimal), `tax_rate` (required, 0–100), `reorder_level` (non-negative integer),
`is_online` (boolean), and `is_active` (boolean).

Responses include the related brand, category, and unit on list, detail, and
update endpoints. Money values are stored as decimal amounts in BDT.

### Brands

| Method | Path | Action |
|---|---|---|
| GET | `/brands` | List |
| POST | `/brands` | Create |
| GET | `/brands/{id}` | View |
| PUT/PATCH | `/brands/{id}` | Update |
| DELETE | `/brands/{id}` | Delete |

Fields: `name` (required), `country_of_origin`.

### Categories

| Method | Path | Action |
|---|---|---|
| GET | `/categories` | List |
| POST | `/categories` | Create |
| GET | `/categories/{id}` | View |
| PUT/PATCH | `/categories/{id}` | Update |
| DELETE | `/categories/{id}` | Delete |

Fields: `name` (required), `parent_id` (nullable category ID).

### Units

| Method | Path | Action |
|---|---|---|
| GET | `/units` | List |
| POST | `/units` | Create |
| GET | `/units/{id}` | View |
| PUT/PATCH | `/units/{id}` | Update |
| DELETE | `/units/{id}` | Delete |

Fields: `name` and `abbreviation` (both required on create).

### Suppliers

| Method | Path | Action |
|---|---|---|
| GET | `/suppliers` | List |
| POST | `/suppliers` | Create |
| GET | `/suppliers/{id}` | View |
| PUT/PATCH | `/suppliers/{id}` | Update |
| DELETE | `/suppliers/{id}` | Delete |

Fields: `name` (required), `contact_person`, `phone`, `email`, `address`,
`is_active`.

## Catalog role access

| Role | View catalog | Create/update catalog | Delete catalog |
|---|---:|---:|---:|
| Admin | Yes | Yes | Yes |
| Manager | Yes | Yes | Yes |
| Pharmacist | Yes | Yes | No |
| Cashier | Yes | No | No |
| Delivery | No | No | No |

User-management policies permit Admin and Manager only. User-management API
routes are not exposed yet.
