# Campus Community Marketplace

A web app for SCU students to buy and sell used items, request moving and delivery help, and coordinate through in-app chat.

## Features

- Create an account with an `@scu.edu` email, sign in, and maintain a profile.
- Confirm an emailed link to earn an **Email verified** badge. Unverified users can still post and message.
- Create, edit, sell, and remove item listings.
- Search listings by name, description, location, or category, and filter by category and condition.
- View listing and moving-help details, and open student profiles with current listings and sold history.
- Add a profile photo; uploaded images must be at least 200 × 200 pixels.
- Create, edit, close, and remove moving or delivery requests.
- Respond to listings and help posts, chat with other students, and agree on pickup and drop-off locations.
- View the straight-line distance between mapped pickup and drop-off locations.

Open a listing or moving-help post and select **View locations on map**. When both coordinates are available, the map displays the straight-line distance without pins. Maps use OpenStreetMap tiles and need an internet connection. The bundled campus examples use approximate building locations; other written locations need coordinates before distance can be calculated.

## Prerequisites

- Docker and a Supabase Postgres project for the app
- PHP 8.1+ with `pdo_sqlite` and Node.js 20+ to run the unit tests directly

## Setup

1. Run `git clone https://github.com/waaohmd/CSCI187-Project.git`.
2. Run `cd CSCI187-Project`.

## Deploy to Render with Supabase Postgres

Create a free Supabase project and a free Docker Web Service in Render. Connect the Render service to the branch containing this Dockerfile. In Supabase, open **Connect** and select **Session pooler**. Set these environment variables in Render using the values from Supabase:

| Variable | Value |
| --- | --- |
| `MARKETPLACE_POSTGRES_DSN` | `pgsql:host=<session-pooler-host>;port=5432;dbname=postgres;sslmode=require` |
| `MARKETPLACE_POSTGRES_USER` | Session pooler username, usually `postgres.<project-ref>` |
| `MARKETPLACE_POSTGRES_PASSWORD` | Supabase database password |

The container creates the tables in a private `marketplace` schema before Apache starts. The hosted database starts empty. Open the Render HTTPS URL and create an account with an `@scu.edu` address and password.

### Email verification

Verify a [sender address in Brevo](https://help.brevo.com/hc/en-us/articles/208836149-Create-a-new-sender-From-name-and-From-email) and create a Brevo API key with transactional email access. Configure these environment variables in Render:

| Variable | Value |
| --- | --- |
| `MARKETPLACE_PUBLIC_URL` | The HTTPS address of the Render app |
| `MARKETPLACE_EMAIL_FROM` | The verified Brevo sender address, such as `verify@example.edu` |
| `BREVO_API_KEY` | The Brevo sending API key |

The app sends a link on registration or sign-in while the account is unverified, up to once every 15 minutes per account. The recipient opens the link and selects **Verify email** within 24 hours. The latest link is single-use, and earlier links stop working when a new one is sent.

Supabase stores accounts in `users` with password hashes, verification status and token hashes in `email_verifications`, and listings, help posts, photos, map points, conversations, and messages in related tables. Existing accounts start with no verification badge until they confirm their email.

## Test

Run `npm run check` for syntax and unit tests. GitHub Actions builds the Docker image and runs `npm run test:api` against an isolated Postgres database. The API tests create test accounts and posts, so point them at a test deployment.

## Troubleshooting

- **"The PHP server is not running."** Open the service's Render HTTPS URL and check the deployment logs.
- **"Use your @scu.edu email address."** Accounts require an SCU email.
- **"Unable to open the database."** Check that the Supabase project is active and that the Render environment contains the session pooler credentials.

## Project documents

All project documents are in the [`docs`](docs) folder:

- [User requirements](docs/REQUIREMENTS.md): what students need from the app.
- [Specifications](docs/SPECIFICATIONS.md): how the app behaves, plus the API reference.
- [CRC diagram](docs/CRC_DIAGRAM.png): the classes, their responsibilities, and collaborators. Edit it in `docs/CRC_DIAGRAM.drawio`.
- [ER diagram](docs/ER_DIAGRAM.png): the database tables and how they relate.

[`data/schema.sql`](data/schema.sql) creates the database tables, and [`data/seed.sql`](data/seed.sql) holds the sample data.

Read `PROJECT_BRIEF.md` and `STYLE_REQUIREMENTS.md` before changing the project.
