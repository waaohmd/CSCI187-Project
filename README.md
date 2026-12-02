# Campus Community Marketplace

A web app for SCU students to buy and sell used items, request moving and delivery help, and coordinate through in-app chat.

**Live app: [campusmarketplace.org](https://campusmarketplace.org/)**

**Demo video (Only people with SCU credentials can access): [https://drive.google.com/file/d/150LKcQyJxAGH-nSj3Qxt5opjND54W3MM/view?usp=sharing](https://drive.google.com/file/d/1TmkopP3Y4BomGfqkDwez_0EIg6r2JwRW/view?usp=sharing)**

## Features

- Create an account with an `@scu.edu` email, sign in, and maintain a profile.
- Confirm an emailed link to earn an **Email verified** badge. Unverified users can still post and message. Use **Resend verification email** in the reminder banner to request a fresh link immediately.
- Create, edit, sell, and remove item listings.
- Reserve an available item, and manage reservations under **My posts**. The seller marks the transaction completed, after which the buyer can rate the seller.
- Search listings by name, description, location, or category, and filter by category and condition.
- View listing and moving-help details, and open student profiles with current listings and sold history.
- Add a profile photo; uploaded images must be at least 200 × 200 pixels.
- Create, edit, close, and remove moving or delivery requests.
- Add estimated item weights and moving-request completion times; filter listings and requests by their estimates and sort requests by time or listings by price.
- View available listings with saved pickup coordinates on the marketplace map.
- After closing a help request, rate a responder from the conversation with one to five stars. Mover profiles show the average and number of ratings.
- Respond to listings and help posts, chat with other students, and agree on pickup and drop-off locations.
- View the straight-line distance between mapped pickup and drop-off locations.

Open a listing or moving-help post and select **View locations on map**. When both coordinates are available, the map displays the straight-line distance without pins. Maps use OpenStreetMap tiles and need an internet connection. The bundled campus examples use approximate building locations; other written locations need coordinates before distance can be calculated.

The marketplace map shows listings that have a pickup point; sellers can choose a point in the listing form. Estimates are optional, and filtering by an estimate excludes posts that do not have one. A rating is linked to a customer's conversation with a responder; the app does not verify that the responder completed the work.

Either participant can cancel an active reservation. Only one buyer can hold an active reservation per item. Completing it marks the listing sold. Reservations do not collect deposits or payments.

## Hosting

Render deploys the PHP app from `main`. Supabase Postgres stores accounts, listings, moving requests, and messages. Brevo sends verification emails with links back to [campusmarketplace.org](https://campusmarketplace.org/).

## Tests

Run `npm run check` for syntax checks and the unit suite. The suite includes direct business-logic tests and model tests using a temporary SQLite database. The local checks use PHP 8.1+ with `pdo_sqlite` and Node.js 20+. GitHub Actions also builds the Docker image and runs `npm run test:api` against an isolated Postgres database.

## Project documents

All project documents are in the [`docs`](docs) folder:

- [User requirements](docs/REQUIREMENTS.md): what students need from the app.
- [Specifications](docs/SPECIFICATIONS.md): how the app behaves, plus the API reference.
- [CRC diagram](docs/CRC_DIAGRAM.png): the classes, their responsibilities, and collaborators. Edit it in `docs/CRC_DIAGRAM.drawio`.
- [ER diagram](docs/ER_DIAGRAM.md): the database tables and their relationships ([image](docs/ER_DIAGRAM.png)).

[`data/schema.sql`](data/schema.sql) creates the database tables, and [`data/seed.sql`](data/seed.sql) holds the sample data.

Read `PROJECT_BRIEF.md` and `STYLE_REQUIREMENTS.md` before changing the project.
