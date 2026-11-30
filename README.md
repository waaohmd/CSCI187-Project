# Campus Community Marketplace

A web app for SCU students to buy and sell used items, request moving and delivery help, and coordinate through in-app chat.

## Features

- Create an account with an `@scu.edu` email, sign in, and maintain a profile.
- Create, edit, sell, and remove item listings.
- Search listings by name, description, location, or category, and filter by category and condition.
- View full listing details, including seller information and verification.
- Create, edit, close, and remove moving or delivery requests.
- Respond to listings and help posts, chat with other students, and agree on pickup and drop-off locations.

## Prerequisites

- PHP 8.1+ with the `pdo_sqlite` extension (included in standard PHP installs; check with `php -m | grep pdo_sqlite`)
- Node.js 20+

## Setup

1. Run `git clone https://github.com/waaohmd/CSCI187-Project.git`.
2. Run `cd CSCI187-Project`.

## Run

Run `php -S localhost:8080 -t .`.

Open [http://localhost:8080](http://localhost:8080), then click **Sign in** and **Create an account**. Use any `@scu.edu` address. The sample users cannot sign in.

## Data storage

The app stores its data in a SQLite database, `data/marketplace.sqlite`. On the first request, the app creates the database from `data/schema.sql` (tables and constraints) and loads the sample data in `data/seed.sql`. Data persists across sessions and server restarts.

- To inspect the data, run `sqlite3 data/marketplace.sqlite` or open the file in any SQLite viewer.
- To start over with only the sample data, stop the server, delete `data/marketplace.sqlite`, and start it again.
- To use a different database file, set `MARKETPLACE_DATABASE=/path/to/file.sqlite` before starting the server.

## Test

Run `npm run check` for syntax checks and unit tests. Unit tests call functions directly and need no server.

Run the API integration tests against a temporary database:

```bash
MARKETPLACE_DATABASE=/tmp/marketplace-test.sqlite php -S 127.0.0.1:8080 -t .
npm run test:api
```

Run the last command in a second terminal. Without `MARKETPLACE_DATABASE`, the tests add accounts to `data/marketplace.sqlite`.

## Troubleshooting

- **"The PHP server is not running."** The page was opened without PHP. Start the server from the **Run** section.
- **"Use your @scu.edu email address."** Accounts require an SCU email.
- **"Unable to open the database."** PHP is missing `pdo_sqlite`, or the server cannot write to the `data` folder.

## Project documents

All project documents are in the [`docs`](docs) folder:

- [User requirements](docs/REQUIREMENTS.md): what students need from the app.
- [Specifications](docs/SPECIFICATIONS.md): how the app behaves, plus the API reference.
- [CRC diagram](docs/CRC_DIAGRAM.png): the classes, their responsibilities, and collaborators. Edit it in `docs/CRC_DIAGRAM.drawio`.
- [ER diagram](docs/ER_DIAGRAM.png): the database tables and how they relate.

[`data/schema.sql`](data/schema.sql) creates the database tables, and [`data/seed.sql`](data/seed.sql) holds the sample data.

Read `PROJECT_BRIEF.md` and `STYLE_REQUIREMENTS.md` before changing the project.
