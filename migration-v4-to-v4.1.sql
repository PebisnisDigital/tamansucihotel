-- Run ONCE on an existing V4 database after backup. Do not run on a fresh V4.1 schema. Existing booking totals are unchanged.
ALTER TABLE room_types ADD COLUMN quarterly BIGINT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN annual BIGINT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN longstay_approved BOOLEAN NOT NULL DEFAULT FALSE;
UPDATE room_types SET nightly=1500000,weekly=7350000,monthly=22500000,quarterly=60750000,annual=191625000,longstay_approved=0 WHERE id='double';
UPDATE room_types SET nightly=1500000,weekly=7350000,monthly=22500000,quarterly=60750000,annual=191625000,longstay_approved=0 WHERE id='twin';
UPDATE room_types SET nightly=2000000,weekly=9800000,monthly=30000000,quarterly=81000000,annual=255500000,longstay_approved=0 WHERE id='suite';
INSERT IGNORE INTO room_types (id,name,stock,max_guests,nightly,weekly,monthly,quarterly,annual,longstay_approved) VALUES
('standard','Standard Room',0,2,1000000,5250000,15000000,40500000,127750000,0),
('double','Deluxe Double',15,2,1500000,7350000,22500000,60750000,191625000,0),
('twin','Deluxe Twin',27,2,1500000,7350000,22500000,60750000,191625000,0),
('suite','Suite Room',3,2,2000000,9800000,30000000,81000000,255500000,0);
CREATE TABLE IF NOT EXISTS offers (id VARCHAR(32) PRIMARY KEY, kind ENUM('package','addon') NOT NULL, name VARCHAR(120) NOT NULL, nights SMALLINT UNSIGNED NOT NULL DEFAULT 0, standard_price BIGINT UNSIGNED NOT NULL, deluxe_price BIGINT UNSIGNED NULL, suite_price BIGINT UNSIGNED NULL, unit VARCHAR(80) NOT NULL, price_max BIGINT UNSIGNED NULL, description TEXT NOT NULL, visible BOOLEAN NOT NULL DEFAULT TRUE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO offers (id,kind,name,nights,standard_price,deluxe_price,suite_price,unit,price_max,description,visible) VALUES
('easy','package','Bali Easy Escape',3,4900000,6300000,7800000,'per 2 guests / room',NULL,'3 nights, airport pickup & drop-off, daily breakfast, 60-minute spa per person, half-day city tour, welcome drink, private tour transport.',1),
('signature','package','Bali Signature',4,7900000,9900000,12200000,'per 2 guests / room',NULL,'4 nights, airport pickup & drop-off, 4 breakfasts, full-day Ubud tour, half-day Denpasar cultural tour, 90-minute spa per person, special dinner for two, private tour transport, welcome amenities.',1),
('complete','package','Bali Complete Experience',6,11900000,14900000,17900000,'per 2 guests / room',NULL,'6 nights, airport pickup & drop-off, 6 breakfasts, 2 lunches, 2 dinners, full-day Ubud tour, Uluwatu sunset tour, Denpasar city & culture tour, 120-minute spa per person, private itinerary transport, welcome drink, concierge assistance.',1),
('living14','package','Bali Living 14 Days',13,13900000,17900000,22900000,'per 2 guests / room',NULL,'13 nights, airport pickup & drop-off, 13 breakfasts, full-day tour, half-day tour, spa per person, 2 dinners, laundry package, Wi-Fi, housekeeping.',1),
('living30','package','Bali Living 30 Days',30,24900000,34900000,44900000,'per 2 guests / room',NULL,'30 nights, airport pickup & drop-off, 30 breakfasts, 4 lunches, 4 dinners, 2 full-day tours, 2 half-day tours, 2 spa treatments per person, laundry package, Wi-Fi, housekeeping, long-stay assistance.',1),
('pickup','addon','Airport pickup – private car',0,350000,NULL,NULL,'per car',NULL,'',1),
('dropoff','addon','Airport drop-off',0,350000,NULL,NULL,'per transfer',NULL,'',1),
('roundtrip','addon','Airport round trip',0,600000,NULL,NULL,'per round trip',NULL,'',1),
('halfday','addon','Half-day tour (4–5 hours)',0,850000,NULL,NULL,'per car',NULL,'',1),
('fullday','addon','Full-day tour (8–10 hours)',0,1500000,NULL,NULL,'per car',NULL,'',1),
('spa60','addon','Spa 60 minutes',0,450000,NULL,NULL,'per person',NULL,'',1),
('spa90','addon','Spa 90 minutes',0,650000,NULL,NULL,'per person',NULL,'',1),
('spa120','addon','Spa 120 minutes',0,850000,NULL,NULL,'per person',NULL,'',1),
('breakfast','addon','Breakfast',0,125000,NULL,NULL,'per person/day',NULL,'',1),
('lunch','addon','Lunch',0,175000,NULL,NULL,'per person',NULL,'',1),
('dinner','addon','Dinner',0,250000,NULL,NULL,'per person',NULL,'',1),
('laundry','addon','Laundry package 5 kg',0,250000,NULL,NULL,'per package',NULL,'',1),
('romantic','addon','Romantic dinner setup',0,750000,NULL,NULL,'per package',NULL,'',1),
('birthday','addon','Birthday surprise',0,500000,NULL,NULL,'on quotation',1500000,'',1),
('photo','addon','Bali photography session',0,1500000,NULL,NULL,'per session',NULL,'',1);
