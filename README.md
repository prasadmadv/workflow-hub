# WorkFlow Hub

WorkFlow Hub is a project and development workflow platform in active development for small software teams. Its intended workspace brings organization membership, projects, tasks, and collaboration into one place.

The current repository is a Laravel API foundation. Authentication, organization management, and organization membership workflows are implemented. These broader workflows and the frontend are planned but not yet implemented.

## Project Introduction

Small software teams often spread project details, responsibilities, and progress across disconnected tools. WorkFlow Hub is intended to provide a shared workspace where teams can organize members and coordinate software project work.

The product is aimed at small development teams, early-stage startups, software agencies, and freelancers coordinating collaborative client work.

**Current status:** backend development is underway. The repository currently provides authentication, organization, membership, and invitation APIs. Several core domain models and database tables exist, but the corresponding APIs are not yet implemented. A WorkFlow Hub frontend is not included.

## Engineering Focus

- Secure multi-tenant backend architecture.
- REST API design and versioning.
- Authentication and authorization.
- Database integrity and transactional operations.
- Automated testing and maintainability.

These are project engineering priorities; implementation currently covers only the authentication, organization, and membership API areas described below.

## Key Features

### Implemented

- User registration, login, logout, and authenticated API access.
- Organization creation, listing, retrieval, and updates.
- Organization member invitations, removal, suspension, and reactivation.
- Personal invitation listing, acceptance, and decline.
- Membership role and status data, with owner checks in the organization membership endpoints.

### Partially implemented

- **Authentication:** session-based registration, login, and logout are present; password reset and user profile management are not.
- **Authorization:** selected organization and membership operations check active owner membership. Product-wide role authorization and Laravel policy classes are not present.
- **Core workflow data:** client, project, and task schema, models, factories, and demo seed data exist. Their APIs and user workflows are not implemented.
- **Collaboration data:** task comments and activity log schema, models, factories, seed data, and relationships exist. Collaboration APIs and product behavior are not implemented.
- **Frontend tooling:** Vite and Tailwind CSS are configured, but the repository does not contain a React/TypeScript application or WorkFlow Hub frontend.

### Planned

- Ownership transfer for organizations.
- Client, project, and task APIs and workflows.
- Project-level and task-level authorization.
- Comment and activity history workflows.
- Dashboard and notifications.
- A React and TypeScript frontend integrated with the API.
- Release and deployment preparation.

## Technology Stack

| Area | Technology |
|---|---|
| Backend | PHP `^8.3`, Laravel `^13.17` |
| Authentication | Laravel Sanctum `^4.0` with stateful API/session support |
| Persistence | Laravel Eloquent and migrations |
| Database | MySQL is the documented target; the example environment defaults to SQLite |
| Testing | PHPUnit `^12.5.12`; test configuration uses in-memory SQLite |
| Frontend asset tooling | Vite `^8.0.0`, Laravel Vite plugin `^3.1`, Tailwind CSS `^4.0.0` |
| Dependency management | Composer and npm |

The repository does not currently include React or TypeScript dependencies.

## Architecture and Engineering Decisions

- **Laravel monolith:** the application is a single Laravel backend with the standard Laravel directory layout. Project architecture documentation describes the intended design as a modular monolith; the current code does not use separate domain-module packages.
- **Versioned REST API:** API routes are grouped under `/api/v1`. Authentication and organization workflows are implemented; other product resources remain planned.
- **Shared database tenancy:** organizations are represented in a shared schema. Organization-owned models such as clients and projects have an `organization_id`; membership rows associate users with organizations.
- **Scoped access checks:** organization retrieval is scoped through the authenticated user’s active memberships. Membership management controllers check for an active owner and scope membership lookup to the selected organization. These protections apply to the implemented organization routes; the repository does not yet provide client, project, or task endpoints whose tenant isolation could be assessed.
- **Authorization approach in current code:** owner role and membership status checks are performed in controllers. No Laravel policy classes were found.
- **Database integrity:** migrations define foreign keys and a unique organization/user membership pair. Organization creation is transactional. Member removal, suspension, and reactivation use transactions and lock the organization row.
- **API responses:** responses commonly include a `message` and sometimes `data`; response shapes vary by endpoint.
- **SPA authentication support:** Sanctum stateful API middleware is enabled, and authentication tests cover the SPA flow.

## Project Structure

```text
.
├── app/
│   ├── Http/
│   │   ├── Controllers/Api/V1/
│   │   ├── Requests/Api/V1/
│   │   └── Resources/Api/V1/
│   ├── Models/
│   └── Services/Auth/
├── database/
│   ├── factories/
│   ├── migrations/
│   └── seeders/
├── docs/
│   ├── architecture/
│   └── product/
├── resources/
│   ├── css/
│   ├── js/
│   └── views/
├── routes/
├── tests/
│   ├── Feature/Api/V1/
│   └── Unit/
├── composer.json
├── package.json
└── phpunit.xml
```

## API Overview

The following routes are registered in `routes/api.php`. Routes marked authenticated use `auth:sanctum`.

| Method | Endpoint | Access | Description |
|---|---|---|---|
| `GET` | `/api/user` | Authenticated | Return the current user. |
| `POST` | `/api/v1/register` | Public | Register and start a session. |
| `POST` | `/api/v1/login` | Public | Authenticate with email and password. |
| `POST` | `/api/v1/logout` | Authenticated | End the current session. |
| `POST` | `/api/v1/organizations` | Authenticated | Create an organization. |
| `GET` | `/api/v1/organizations` | Authenticated | List active organizations for the current user. |
| `GET` | `/api/v1/organizations/{organization}` | Authenticated | Retrieve an accessible organization. |
| `PATCH` | `/api/v1/organizations/{organization}` | Authenticated | Update an accessible organization. |
| `GET` | `/api/v1/organizations/{organization}/members` | Authenticated | List organization members; requires an active owner. |
| `POST` | `/api/v1/organizations/{organization}/members` | Authenticated | Invite an existing user; requires an active owner. |
| `DELETE` | `/api/v1/organizations/{organization}/members/{membership}` | Authenticated | Remove a member or cancel an invitation; requires an active owner. |
| `PATCH` | `/api/v1/organizations/{organization}/members/{membership}/suspend` | Authenticated | Suspend an active membership; requires an active owner. |
| `PATCH` | `/api/v1/organizations/{organization}/members/{membership}/reactivate` | Authenticated | Reactivate a suspended membership; requires an active owner. |
| `GET` | `/api/v1/my/invitations` | Authenticated | List the current user’s pending invitations. |
| `POST` | `/api/v1/my/invitations/{membership}/accept` | Authenticated | Accept the current user’s pending invitation. |
| `DELETE` | `/api/v1/my/invitations/{membership}/decline` | Authenticated | Decline the current user’s pending invitation. |

No client, project, task, comment, dashboard, notification, or ownership-transfer endpoints are currently registered. Laravel’s `/up` health route is configured separately from the API.

## Installation and Setup

### Prerequisites

- PHP 8.3 or later compatible with the project’s `^8.3` constraint.
- Composer.
- Node.js and npm for building the Vite assets.
- A database supported by the Laravel database configuration. MySQL is the documented application target; the example environment defaults to SQLite.

### Get the source

```bash
git clone <repository-url>
cd workflow-hub
```

Replace `<repository-url>` with the repository’s actual clone URL.

### Install dependencies

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configure the local database connection in `.env` for the database you intend to use. Do not use a production database for local development or tests.

### Create the database schema

```bash
php artisan migrate
```

To load the repository’s demo organization and sample records:

```bash
php artisan db:seed
```

### Start the backend

```bash
php artisan serve
```

The Laravel application will use its configured local address. The API routes are under `/api/v1`.

### Build frontend assets

The repository includes Vite and Tailwind asset tooling. It does not currently include a React/TypeScript frontend.

```bash
npm install
npm run dev
```

To build the assets:

```bash
npm run build
```

## Testing

PHPUnit is configured with `Unit` and `Feature` test suites. Database-backed tests use Laravel’s `RefreshDatabase` trait and the in-memory SQLite connection configured in `phpunit.xml`.

Run the suite with:

```bash
php artisan test
```

Existing tests cover authentication and Sanctum SPA behavior, organization management, organization membership and invitation workflows, database factories and seeding, and the login rate limiter. The suite was not run while preparing this documentation.

## Development Roadmap

| Area | Current status |
|---|---|
| Foundation | Laravel application, migrations, factories, seeders, and PHPUnit configuration are present. |
| Authentication | Registration, login, logout, Sanctum protection, and login rate limiting are implemented; password reset and profile management remain outstanding. |
| Organizations | Organization create, list, view, and update endpoints are implemented. |
| Membership management | Invitation, cancellation/removal, suspension, reactivation, and personal invitation acceptance/decline are implemented. Ownership transfer remains to be implemented. |
| Authorization | Owner checks exist for selected organization operations. Consistent role authorization across all product resources remains outstanding. |
| Core workflows | Client, project, and task database models exist; their API workflows remain to be built. |
| Collaboration | Comment and activity data structures exist; their API workflows remain to be built. |
| Frontend integration | Planned; Vite and Tailwind tooling are present, but no React/TypeScript application or WorkFlow Hub frontend is included. |
| Release preparation | Deployment and release configuration are not documented as complete in this repository. |

## License and Contributions

No LICENSE file is currently included. The Composer package metadata declares MIT, but the repository's distribution license should be formally established by adding the appropriate LICENSE file.

No contribution guide or contribution policy was found in the repository.
