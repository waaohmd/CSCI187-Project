-- Sample data loaded once, when the app creates a new database.
-- Sample users have an empty password_hash, so nobody can sign in as them.
-- Create your own account in the app to post, message, and edit.

INSERT INTO users (id, name, email, password_hash, residence, bio, created_at) VALUES
    ('usr_hue',    'Hue N.',    'hue.n@scu.edu',        '', 'Graham Residence Hall',  'Senior moving out after graduation.',                 '2026-10-18T12:00:00Z'),
    ('usr_taylor', 'Taylor R.', 'taylor.r@scu.edu',     '', 'Campisi Residence Hall', 'Sophomore who can help with deliveries on weekends.', '2026-10-18T12:00:00Z'),
    ('usr_amara',  'Amara L.',  'amara.l@scu.edu',      '', 'Graham Residence Hall',  'Junior selling furniture before study abroad.',       '2026-10-18T12:00:00Z'),
    ('usr_jordan', 'Jordan P.', 'jordan.p@scu.edu',     '', '',                       'Student available to help with deliveries.',         '2026-10-18T12:00:00Z');

INSERT INTO listings (id, owner_id, name, description, price, category, category_detail, condition, location, status, created_at) VALUES
    ('lst_1001', 'usr_hue',    'Compact mini fridge',   'Clean 3.1 cu ft fridge with a small freezer compartment. Fits easily under a lofted dorm bed.',   65, 'Appliances', '', 'Good',     'Cowell Health Center',    'available', '2026-10-19T16:20:00Z'),
    ('lst_1002', 'usr_taylor', 'Solid wood study desk', 'Sturdy desk with a wide work surface. A few small marks from normal use; legs detach for moving.', 48, 'Furniture',  '', 'Good',     'Campisi Residence Hall', 'available', '2026-10-19T15:10:00Z'),
    ('lst_1003', 'usr_amara',  'Comfy reading chair',   'Cozy accent chair for a bedroom or reading corner. No stains or tears.',                          35, 'Furniture',  '', 'Like new', 'Graham Residence Hall',  'available', '2026-10-18T22:40:00Z');

INSERT INTO listing_photos (listing_id, position, photo) VALUES
    ('lst_1001', 0, 'assets/mini-fridge.svg'),
    ('lst_1002', 0, 'assets/desk.svg'),
    ('lst_1003', 0, 'assets/chair.svg');

INSERT INTO help_posts (id, owner_id, title, type, from_location, to_location, date, time, offer, details, status, created_at) VALUES
    ('hlp_2001', 'usr_taylor', 'Help move a desk',                   'Moving & lifting', 'Campisi Residence Hall', 'Leavey Event Center',             '2026-12-12', '17:30', 24, 'The desk is disassembled; I need a second person to help move the desktop.', 'open', '2026-10-19T17:00:00Z'),
    ('hlp_2002', 'usr_jordan', 'Mini fridge delivery near campus',  'Delivery',         'Graham Residence Hall',  'Safeway, 2605 The Alameda',        '2026-12-13', '14:00', 18, 'A car or hand cart would be helpful.',                                      'open', '2026-10-19T18:10:00Z');

INSERT INTO conversations (id, post_type, listing_id, help_post_id, post_title, owner_id, responder_id, pickup_location, dropoff_location, created_at, updated_at) VALUES
    ('cnv_3001', 'listing', 'lst_1001', NULL, 'Compact mini fridge', 'usr_hue', 'usr_jordan', 'Cowell Health Center', 'Leavey Event Center', '2026-10-20T09:15:00Z', '2026-10-20T09:42:00Z');

INSERT INTO messages (id, conversation_id, sender_id, body, created_at) VALUES
    ('msg_4001', 'cnv_3001', 'usr_jordan', 'Hi! Is the mini fridge still available? I could pick it up this weekend.', '2026-10-20T09:15:00Z'),
    ('msg_4002', 'cnv_3001', 'usr_hue',    'Yes, it is. Saturday afternoon works for me at Cowell Health Center.',     '2026-10-20T09:42:00Z');
