# Specifications — Campus Community Marketplace

These specifications describe how the MVP behaves. Each section maps to the matching heading in [REQUIREMENTS.md](REQUIREMENTS.md), and numbers in brackets name the requirements it covers.

## Architecture

- **Frontend:** `index.php` renders the page; `assets/app.js` handles views, forms, and API calls; `assets/marketplace.js` holds DOM-free rules; `assets/styles.css` styles the page.
- **Controller:** `api.php` manages the session, routes HTTP requests to the models, and translates their errors into JSON responses. It contains no business rules.
- **Models:** `src/PostModel.php` manages listings and help posts. `src/UserModel.php` manages accounts and profiles. `src/ConversationModel.php` manages responses, messages, meeting locations, and mover ratings. `src/ReservationModel.php` manages reservations and seller ratings. `src/EmailVerification.php` sends and confirms email verification links.
- **Domain:** `src/Domain.php` contains plain validation, permission, and lookup functions.
- **Storage:** `src/Store.php` uses PDO with PostgreSQL in the deployed app and SQLite in local model tests. `data/schema.sql` defines the tables, and `data/seed.sql` contains the initial campus records for a newly seeded SQLite database.

See the [CRC diagram](CRC_DIAGRAM.png) for the classes and the [ER diagram](ER_DIAGRAM.md) for the data model.

## Specifications for posting [1–5]

1. When a signed-in user clicks **List an item**, the system opens a form with fields for item name, description, price, category (dropdown), condition (dropdown), pickup location, and up to four photos. When the user picks `Other` as the category, the form shows a **Category name** text box. Every required field in the posting, help, account, and profile forms is marked with a red asterisk (*). When a signed-out user clicks **List an item**, the system opens **Sign in**.
2. When the user submits the form with valid fields, the system creates a listing owned by the user with status `available` and adds it to the top of the Marketplace list. Otherwise the system shows an error message and creates nothing.
3. The system accepts a listing only when all of these rules hold:
   - `name` is 1–80 characters.
   - `description` is 1–800 characters.
   - `price` is a number from 0 to 100,000.
   - `category` is one of `Furniture`, `Appliances`, `Electronics`, `Clothing`, `School supplies`, or `Other`.
   - `category_detail` is 1–40 characters when `category` is `Other`, and is stored as empty otherwise. Listings show this name in place of `Other`, and search matches it.
   - `condition` is one of `Like new`, `Good`, `Fair`, or `Well loved`.
   - `location` is 1–100 characters.
   - `photos` contains at most four PNG, JPEG, or WebP images. The form rejects any photo larger than 1 MB. A listing with no photos shows a "No photo provided" placeholder image.
4. When a signed-in user clicks **Post moving help** on the Moving help page, the system opens a form with fields for title, type (dropdown), cash offer, pickup location, drop-off location, date, preferred time, and details.
5. When the user submits the form with valid fields, the system creates a help post with status `open` and adds it to the top of the Moving help list. Otherwise the system shows an error message and creates nothing.
6. The system accepts a help post only when all of these rules hold:
   - `title` is 1–100 characters.
   - `type` is one of `Delivery`, `Moving & lifting`, `Hauling`, or `Driving`.
   - `offer` is a number from 1 to 10,000.
   - `from_location` and `to_location` are each 1–120 characters.
   - `date` uses the format `YYYY-MM-DD`. The form does not allow a date before today.
   - `time` uses the format `HH:MM`. When the date is today, the form does not allow a time earlier than the current time (for example, at 1:30 PM it rejects 10:00 AM today). The form checks this again when the user submits.
   - `details` is 1–600 characters.
7. The **My posts** page displays the user's available listings and help posts, plus separate counts of available listings, sold listings, and help posts. The profile displays current listings and sold history.
8. When the user clicks **Edit** on their post, the system opens the form filled with the post's current values. When the user clicks **Save changes**, the system validates and saves the post using the same rules as creating it.
9. When the user clicks **Mark sold** on an available listing, the system sets its status to `sold` and hides the **Mark sold** button.
10. When the user clicks **Mark closed** on an open help post, the system sets its status to `closed`, removes it from the Moving help page, keeps it in **My posts**, and hides the **Mark closed** button.
11. When the user clicks **Remove** on their post, the system asks "Remove this post? This action cannot be undone." When the user confirms, the system deletes the post from every list. When the user cancels, nothing changes.
12. When a user tries to edit, sell, close, or remove a post they do not own, the API rejects the request with status `403`.

## Specifications for responding and buying [6–10]

1. When the user clicks **Campus Marketplace**, the system opens the Marketplace page.
2. The system displays **List an item** on the Marketplace page and **Post moving help** on the Moving help page.
3. The Marketplace page displays every listing's photo, name, price, category, condition, description, pickup location, seller, and seller verification, newest first. Signed-out visitors can browse.
4. When the user types in **Search**, the system shows only listings whose name, description, pickup location, category, or custom category name contains the text, ignoring case.
5. When the user selects a **Category** or **Condition** filter, the system shows only listings that match every selected filter.
6. When no listing matches the search or filters, the system shows "No items match your search" and a **Clear filters** button that resets them. When there are no listings at all, it shows "No items for sale yet" and a **List an item** button.
7. The system hides sold listings from the marketplace and displays them in the seller's profile history.
8. When the user clicks **View details**, the system shows the listing's photos, description, price, category, condition, pickup location, and the seller's name, verification, residence, and bio.
9. When a buyer clicks **Message seller**, the system asks for a message and an optional drop-off location, then starts a conversation with the seller.
10. The Moving help page displays every open help post's title, type, route, details, date and time, poster, poster verification, and cash offer. When there are no open help posts, it shows "No open help requests" and a **Post moving help** button.
11. When a mover clicks **Respond** on a help post, the system asks for a message, then starts a conversation with the poster.
12. The system hides the response buttons on the user's own posts and on sold listings. The API rejects a response to the user's own post with status `422` and a response to a sold listing or closed help post with status `409`.
13. When a user responds to the same post again, the system adds the message to their existing conversation.

## Specifications for contact and coordination [11–12]

1. The **Messages** page lists the user's conversations, most recently active first, with the post title, the other user, and the latest message.
2. When the user opens a conversation, the system displays each message's sender, text, and time in the order they were sent, plus the other user's verification.
3. When the user clicks **Send**, the system adds a message of 1–1,000 characters to the conversation.
4. The open page checks for new messages every five seconds.
5. Each conversation stores a pickup and a drop-off location of up to 120 characters. A listing response starts with the listing's pickup location and the buyer's drop-off location. A help response starts with the help post's locations.
6. When either participant clicks **Save locations**, the system updates both locations for both participants.
7. When a user tries to read or change a conversation they are not part of, the API rejects the request with status `403`.

## Map locations

- Pickup and drop-off remain text inputs. The detail map displays straight-line distance without pins when both coordinates are available.
- Only the post owner can edit the post or update a conversation's locations. Bundled campus sample names use approximate building coordinates; other written locations need coordinates before distance is available.
- The API accepts optional `map_points` containing `pickup_lat`, `pickup_lng`, `dropoff_lat`, and `dropoff_lng`. It rejects malformed, out-of-range, or incomplete coordinate pairs.

## Specifications for authentication [13–15]

1. When the user clicks **Create an account**, the system asks for a name, an `@scu.edu` email, and a password of 8–72 characters. The system rejects any other email domain and any email that already has an account.
2. When the user clicks **Sign in**, the system checks their email and password and starts a session. A failed attempt shows "Email or password is incorrect." without saying which field failed.
3. When the user clicks **Sign out**, the system ends the session and opens the Marketplace page.
4. Creating or changing posts, responding, messaging, and opening **My posts**, **Messages**, or **Profile** require a signed-in user. The API rejects signed-out requests with status `401`.
5. The **Profile** page lets the user change their name (1–80 characters), residence (up to 100 characters), and bio (up to 300 characters). The email cannot change.
6. Registration and sign-in send unverified users a single-use link without a resend cooldown. Opening it and confirming within 24 hours marks the account as verified. Public account data uses `verified` to show the Email verified badge. Unverified accounts can use all marketplace features.
7. Public profiles include `id`, `name`, `residence`, `bio`, and an optional avatar. They never include the email or password hash. Profiles display the user's current and sold listings.

**Email delivery:** The server needs a verified Brevo sender address and a Brevo API key. If delivery is unavailable, account creation and sign-in still work.

## API reference

All requests go to `api.php`. Set `resource` to `auth`, `profile`, `listings`, `help`, or `conversations`. Sessions use the `PHPSESSID` cookie.

| Method | Query | Body | Sign-in | Result |
| --- | --- | --- | --- | --- |
| `GET` | `resource=auth` | none | No | `200` with the signed-in account, or `null` |
| `POST` | `resource=auth&action=register` | `name`, `email`, `password` | No | `201` with the account, signed in |
| `POST` | `resource=auth&action=login` | `email`, `password` | No | `200` with the account, signed in |
| `POST` | `resource=auth&action=resend-verification` | none | Yes | `200` with the account and `verification_email`: `sent`, `unavailable`, or `verified` |
| `POST` | `resource=auth&action=logout` | none | No | `200` with `null` |
| `GET` | `resource=profile&id=…` | none | No | `200` with a public profile |
| `PUT` | `resource=profile` | `name`, `residence`, `bio` | Yes | `200` with the updated account |
| `GET` | `resource=listings` or `help` | none | No | `200` with every post and its `owner` |
| `POST` | `resource=listings` or `help` | post fields | Yes | `201` with the new post |
| `POST` | `resource=listings&id=…&action=sell` | none | Yes | `200` with the listing marked `sold` |
| `POST` | `resource=help&id=…&action=close` | none | Yes | `200` with the help post marked `closed` |
| `PUT` | `resource=listings` or `help`, `id` | post fields | Yes | `200` with the updated post |
| `DELETE` | `resource=listings` or `help`, `id` | none | Yes | `200` with the deleted post |
| `GET` | `resource=conversations` | none | Yes | `200` with the user's conversations |
| `GET` | `resource=conversations&id=…` | none | Yes | `200` with one conversation |
| `POST` | `resource=conversations` | `post_type`, `post_id`, `body`, optional `pickup_location` and `dropoff_location` | Yes | `201` with the conversation |
| `POST` | `resource=conversations&id=…&action=message` | `body` | Yes | `201` with the conversation |
| `PUT` | `resource=conversations&id=…` | `pickup_location`, `dropoff_location` | Yes | `200` with the conversation |

Set `post_type` to `listing` or `help`. Successful responses use the shape `{ "data": … }`. Failed responses use the shape `{ "error": "…", "field": "…" }`, where `field` appears only on validation failures.

| Status | Meaning |
| --- | --- |
| `400` | The body is not valid JSON, or `id` is missing. |
| `401` | The user must sign in, or the email or password is incorrect. |
| `403` | The post or conversation belongs to other users. |
| `404` | The resource, action, or record does not exist. |
| `405` | The method is not supported. |
| `409` | The email already has an account, or the post is sold or closed. |
| `422` | A field failed validation. |
| `500` | The database could not be opened, read, or written. |

## Data model

The deployed app stores its data in PostgreSQL; model tests also exercise the SQLite schema. [`data/schema.sql`](../data/schema.sql) defines the 14 tables and their constraints. The [ER diagram](ER_DIAGRAM.md) shows every table, column, and foreign key, including reservations and ratings.

1. Data persists across sessions and server restarts. The app supports creating, reading, updating, and deleting listings and help posts; creating, reading, and updating accounts, conversations, and messages.
2. The deployment initializes the PostgreSQL schema at startup without replacing existing records. A newly seeded SQLite database loads `data/seed.sql` once; opening an existing database does not reload it.
3. All queries use prepared statements with bound parameters, so user input is never inserted directly into SQL.
4. Creating a post with its photos, and creating a conversation with its first message, each run in a transaction, so either every row is saved or none is.
5. Foreign keys and `CHECK` constraints reject invalid data even if the app's own validation is bypassed.

| Record | Table | ID format | Status values |
| --- | --- | --- | --- |
| User | `users` | `usr_` + random hex | none |
| Listing | `listings` (photos in `listing_photos`) | `lst_` + random hex | `available` or `sold` |
| Help post | `help_posts` | `hlp_` + random hex | `open` or `closed` |
| Conversation | `conversations` | `cnv_` + random hex | none |
| Message | `messages` | `msg_` + random hex | none |

All timestamps use ISO 8601 in UTC. Sample users have an empty `password_hash`, so nobody can sign in as them.

## Testing

- The unit suite tests validation, filtering, scheduling, map behavior, and other rules directly without a web server. Some `.unit.php` files exercise models with a temporary SQLite database; those are database integration tests, not isolated unit tests.
- `tests/database.unit.php` checks that data survives a restart, that sample data loads only once, and that constraints, cascades, and transactions work.
- `tests/api.test.mjs` is the integration test. It sends HTTP requests to a running PHP server.
- Every core feature has a test of its expected behavior, plus tests for boundaries, invalid input, and failure states.
