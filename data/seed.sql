-- Initial campus marketplace records for a newly created database.
-- These accounts cannot sign in because they have no password.

INSERT INTO users (id, name, email, password_hash, residence, bio, created_at) VALUES
    ('usr_hue', 'Hue N.', 'hue.n@scu.edu', '', 'Graham Residence Hall', 'Santa Clara student offering household items.', '2026-10-18T12:00:00Z'),
    ('usr_taylor', 'Taylor R.', 'taylor.r@scu.edu', '', 'Campisi Residence Hall', 'Santa Clara student interested in campus sustainability.', '2026-10-18T12:00:00Z'),
    ('usr_amara', 'Amara L.', 'amara.l@scu.edu', '', 'Graham Residence Hall', 'Santa Clara student sharing useful items with the community.', '2026-10-18T12:00:00Z'),
    ('usr_jordan', 'Jordan P.', 'jordan.p@scu.edu', '', '', 'Santa Clara student available for local deliveries.', '2026-10-18T12:00:00Z');

-- Demonstrate the email verification badge on one sample seller.
INSERT INTO email_verifications (user_id, token_hash, sent_at, expires_at, email_verified_at) VALUES
    ('usr_hue', NULL, 0, 0, 0);

INSERT INTO listings (id, owner_id, name, description, price, category, category_detail, condition, location, status, created_at) VALUES
    ('lst_campus_fridge', 'usr_hue', 'Compact Refrigerator with Freezer', 'Sample listing. A clean compact refrigerator with an integrated freezer compartment. Suitable for a residence hall room or apartment.', 75, 'Appliances', '', 'Good', 'Graham Residence Hall', 'available', '2026-11-30T18:00:00Z'),
    ('lst_campus_desk', 'usr_taylor', 'Wooden Study Desk', 'A sturdy study desk with a spacious work surface. The legs can be detached for convenient transport.', 55, 'Furniture', '', 'Good', 'Campisi Residence Hall', 'available', '2026-11-30T17:00:00Z'),
    ('lst_campus_chair', 'usr_amara', 'Upholstered Reading Chair', 'A comfortable upholstered chair in excellent condition. Suitable for a bedroom or shared living area.', 40, 'Furniture', '', 'Like new', 'Cowell Health Center', 'available', '2026-11-30T16:00:00Z');

INSERT INTO listing_photos (listing_id, position, photo) VALUES
    ('lst_campus_fridge', 0, 'assets/sample-photos/mini-fridge.jpg'),
    ('lst_campus_desk', 0, 'assets/sample-photos/desk.jpg'),
    ('lst_campus_chair', 0, 'assets/sample-photos/chair.jpg');

INSERT INTO help_posts (id, owner_id, title, type, from_location, to_location, date, time, offer, details, status, created_at) VALUES
    ('hlp_campus_desk', 'usr_taylor', 'Move a Study Desk', 'Moving & lifting', 'Campisi Residence Hall', 'Leavey Event Center', '2027-06-12', '14:00', 30, 'Assistance is needed to carry a disassembled desk and load it into a vehicle.', 'open', '2026-11-30T18:00:00Z'),
    ('hlp_campus_fridge', 'usr_jordan', 'Deliver a Compact Refrigerator', 'Delivery', 'Graham Residence Hall', 'Safeway, 2605 The Alameda', '2027-06-13', '10:30', 25, 'A vehicle or hand truck is requested for a compact refrigerator delivery.', 'open', '2026-11-30T17:00:00Z'),
    ('hlp_campus_chair', 'usr_amara', 'Transport a Reading Chair', 'Hauling', 'Cowell Health Center', 'Graham Residence Hall', '2027-06-14', '15:00', 20, 'Please assist with transporting one upholstered chair between campus locations.', 'open', '2026-11-30T16:00:00Z');

INSERT INTO help_post_photos (help_post_id, photo) VALUES
    ('hlp_campus_desk', 'assets/sample-photos/moving-desk.jpg'),
    ('hlp_campus_fridge', 'assets/sample-photos/moving-fridge.jpg'),
    ('hlp_campus_chair', 'assets/sample-photos/chair.jpg');

INSERT INTO post_estimates (post_id, post_type, weight_lb, duration_minutes) VALUES
    ('lst_campus_fridge', 'listings', 55, NULL), ('lst_campus_desk', 'listings', 85, NULL), ('lst_campus_chair', 'listings', 45, NULL),
    ('hlp_campus_desk', 'help', 85, 45), ('hlp_campus_fridge', 'help', 55, 35), ('hlp_campus_chair', 'help', 45, 25);

INSERT INTO post_map_points (post_id, post_type, pickup_lat, pickup_lng, dropoff_lat, dropoff_lng) VALUES
    ('lst_campus_fridge', 'listings', 37.3475, -121.937222, NULL, NULL),
    ('lst_campus_desk', 'listings', 37.347778, -121.936667, NULL, NULL),
    ('lst_campus_chair', 'listings', 37.3481965, -121.9356542, NULL, NULL),
    ('hlp_campus_desk', 'help', 37.347778, -121.936667, 37.34917, -121.93524),
    ('hlp_campus_fridge', 'help', 37.3475, -121.937222, 37.3451853, -121.9364534),
    ('hlp_campus_chair', 'help', 37.3481965, -121.9356542, 37.3475, -121.937222);

INSERT INTO conversations (id, post_type, listing_id, help_post_id, post_title, owner_id, responder_id, pickup_location, dropoff_location, created_at, updated_at) VALUES
    ('cnv_3001', 'listing', 'lst_campus_fridge', NULL, 'Compact Refrigerator with Freezer', 'usr_hue', 'usr_jordan', 'Graham Residence Hall', 'Leavey Event Center', '2026-11-30T09:15:00Z', '2026-11-30T09:42:00Z');
INSERT INTO messages (id, conversation_id, sender_id, body, created_at) VALUES
    ('msg_4001', 'cnv_3001', 'usr_jordan', 'Hello, is the refrigerator still available?', '2026-11-30T09:15:00Z'),
    ('msg_4002', 'cnv_3001', 'usr_hue', 'Yes, it is available. Please let me know when you would like to collect it.', '2026-11-30T09:42:00Z');
