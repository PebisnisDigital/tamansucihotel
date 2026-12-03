CREATE TABLE IF NOT EXISTS room_types (
 id VARCHAR(24) PRIMARY KEY, name VARCHAR(100) NOT NULL, stock SMALLINT UNSIGNED NOT NULL, max_guests SMALLINT UNSIGNED NOT NULL DEFAULT 2,
 nightly INT UNSIGNED NOT NULL, weekly INT UNSIGNED NOT NULL, monthly INT UNSIGNED NOT NULL, quarterly BIGINT UNSIGNED NOT NULL, annual BIGINT UNSIGNED NOT NULL, longstay_approved BOOLEAN NOT NULL DEFAULT FALSE, active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO room_types (id,name,stock,max_guests,nightly,weekly,monthly,quarterly,annual,longstay_approved) VALUES
('standard','Standard Room',0,2,1000000,5250000,15000000,40500000,127750000,0),
('double','Deluxe Double',15,2,1500000,7350000,22500000,60750000,191625000,0),
('twin','Deluxe Twin',27,2,1500000,7350000,22500000,60750000,191625000,0),
('suite','Suite Room',3,2,2000000,9800000,30000000,81000000,255500000,0);
CREATE TABLE IF NOT EXISTS admins (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(254) UNIQUE NOT NULL, password_hash VARCHAR(255) NOT NULL, role ENUM('owner','reception','manager','housekeeping','technician','accounting') NOT NULL DEFAULT 'owner', active BOOLEAN NOT NULL DEFAULT TRUE, display_name VARCHAR(100) NOT NULL DEFAULT '', auth_version INT UNSIGNED NOT NULL DEFAULT 1, must_change_password BOOLEAN NOT NULL DEFAULT FALSE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS vouchers (
 code VARCHAR(32) PRIMARY KEY, percent TINYINT UNSIGNED NOT NULL, active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS bookings (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ref VARCHAR(32) UNIQUE NOT NULL, lookup_hash CHAR(64) NOT NULL, room_id VARCHAR(24) NOT NULL,
 checkin DATE NOT NULL, checkout DATE NOT NULL, qty SMALLINT UNSIGNED NOT NULL, guests SMALLINT UNSIGNED NOT NULL,
 guest_name VARCHAR(120) NOT NULL, email VARCHAR(254) NOT NULL, phone VARCHAR(40) NOT NULL,
 subtotal BIGINT UNSIGNED NOT NULL, discount BIGINT UNSIGNED NOT NULL DEFAULT 0, total BIGINT UNSIGNED NOT NULL, voucher VARCHAR(32) NULL,
 status ENUM('pending','confirmed','checkedin','checkedout','cancelled','expired') NOT NULL DEFAULT 'pending',
 payment ENUM('unpaid','paid','refunded') NOT NULL DEFAULT 'unpaid', expires_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (room_id) REFERENCES room_types(id), INDEX occupancy (room_id,status,checkin,checkout), INDEX expiry (status,expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS audit_log (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, admin_id BIGINT UNSIGNED NOT NULL, booking_id BIGINT UNSIGNED NULL, event VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(admin_id) REFERENCES admins(id), FOREIGN KEY(booking_id) REFERENCES bookings(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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

CREATE TABLE IF NOT EXISTS payment_settings (
 id TINYINT UNSIGNED PRIMARY KEY, provider VARCHAR(32) NOT NULL DEFAULT 'indopay',
 merchant_reference VARCHAR(120) NOT NULL DEFAULT '', requested_channels VARCHAR(120) NOT NULL DEFAULT '',
 updated_by BIGINT UNSIGNED NULL, updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO payment_settings(id) VALUES(1);

CREATE TABLE IF NOT EXISTS notification_templates (
 template_key VARCHAR(32) PRIMARY KEY, body VARCHAR(1200) NOT NULL, updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hotel_settings (
 id TINYINT UNSIGNED PRIMARY KEY, hotel_name VARCHAR(100) NOT NULL DEFAULT 'Hotel Taman Suci',
 location_label VARCHAR(100) NOT NULL DEFAULT 'Denpasar, Bali', address VARCHAR(255) NOT NULL DEFAULT 'Jl. Imam Bonjol No. 45, Denpasar, Bali, Indonesia',
 phone VARCHAR(40) NOT NULL DEFAULT '0889-8607-3155', email VARCHAR(254) NOT NULL DEFAULT 'adm.tamansuci@gmail.com',
 accent CHAR(7) NOT NULL DEFAULT '#e9b968', logo_url VARCHAR(500) NOT NULL DEFAULT '', updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO hotel_settings(id) VALUES(1);

CREATE TABLE IF NOT EXISTS product_media (
 kind ENUM('room','offer') NOT NULL, product_id VARCHAR(32) NOT NULL, photo_url VARCHAR(1000) NOT NULL, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY(kind,product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS physical_rooms (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, room_type_id VARCHAR(24) NOT NULL, room_number VARCHAR(30) NOT NULL UNIQUE, floor_label VARCHAR(30) NOT NULL DEFAULT '', created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(room_type_id) REFERENCES room_types(id), INDEX(room_type_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS room_assignments (
 booking_id BIGINT UNSIGNED NOT NULL, physical_room_id BIGINT UNSIGNED NOT NULL, assigned_at DATETIME DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(booking_id,physical_room_id), INDEX(physical_room_id),
 FOREIGN KEY(booking_id) REFERENCES bookings(id), FOREIGN KEY(physical_room_id) REFERENCES physical_rooms(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS housekeeping_status (
 physical_room_id BIGINT UNSIGNED PRIMARY KEY, status ENUM('inspection','ready','dirty','cleaning') NOT NULL DEFAULT 'inspection', updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(physical_room_id) REFERENCES physical_rooms(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS maintenance_blocks (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, physical_room_id BIGINT UNSIGNED NOT NULL, start_date DATE NOT NULL, end_date DATE NOT NULL, reason VARCHAR(255) NOT NULL,
 kind ENUM('repair','renovation','out_of_order') NOT NULL, active BOOLEAN NOT NULL DEFAULT TRUE, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, released_at DATETIME NULL,
 FOREIGN KEY(physical_room_id) REFERENCES physical_rooms(id), INDEX(physical_room_id,active,start_date,end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cash_ledger (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, entry_date DATE NOT NULL, direction ENUM('in','out') NOT NULL,
 category VARCHAR(32) NOT NULL, amount BIGINT UNSIGNED NOT NULL, method ENUM('cash','bank','qris','other','unspecified') NOT NULL DEFAULT 'unspecified',
 description VARCHAR(255) NOT NULL, booking_id BIGINT UNSIGNED NULL, source ENUM('manual','booking_payment','booking_refund','reversal') NOT NULL,
 request_key CHAR(32) NULL UNIQUE, reversal_of BIGINT UNSIGNED NULL UNIQUE, admin_id BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY booking_event(booking_id,source), INDEX(entry_date,id),
 FOREIGN KEY(booking_id) REFERENCES bookings(id), FOREIGN KEY(admin_id) REFERENCES admins(id), FOREIGN KEY(reversal_of) REFERENCES cash_ledger(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS crm_preferences (
 profile_key CHAR(64) PRIMARY KEY, vip BOOLEAN NOT NULL DEFAULT FALSE,
 marketing_state ENUM('unknown','granted','withdrawn') NOT NULL DEFAULT 'unknown',
 consent_evidence VARCHAR(255) NOT NULL DEFAULT '', consent_at DATETIME NULL,
 consent_admin_id BIGINT UNSIGNED NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(consent_admin_id) REFERENCES admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS catalog_checkout (
 product_kind ENUM('room','offer') NOT NULL, product_id VARCHAR(32) NOT NULL, variant VARCHAR(16) NOT NULL, checkout_url VARCHAR(2000) NOT NULL DEFAULT '', updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY(product_kind,product_id,variant)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO offers(id,kind,name,nights,standard_price,deluxe_price,suite_price,unit,price_max,description,visible) VALUES
('ex-newyear','package','New Year Exclusive Package 2026–2027',2,9900000,9900000,9900000,'per 2 guests / room',NULL,'Celebrate the New Year in Bali with a special experience for you and your partner.',1),
('ex-honeymoon','package','Exclusive Honeymoon Package',2,7900000,8900000,10900000,'per 2 guests / room',NULL,'Celebrate the beginning of your love story with a romantic, memorable honeymoon in Bali.',1),
('ex-anniversary','package','Wedding Anniversary Exclusive',2,7500000,8500000,10500000,'per 2 guests / room',NULL,'Every year together is a story worth celebrating. Enjoy a special moment with romantic service and Bali experiences designed to create beautiful memories.',1),
('ex-mini-self','addon','Mini Cooper · Self-drive',0,1500000,NULL,NULL,'per day',2500000,'Stylish city driving, perfect for couples, leisure trips, photography and lifestyle experiences.',1),
('ex-mini-driver','addon','Mini Cooper · With driver',0,1800000,NULL,NULL,'per day',2800000,'Stylish city driving, perfect for couples, leisure trips, photography and lifestyle experiences.',1),
('ex-alphard','addon','Toyota Alphard · With driver',0,2000000,NULL,NULL,'per day',3000000,'Premium family transportation, VIP airport transfers and business or executive travel.',1),
('ex-porsche','addon','Porsche · Professional driver',0,7000000,NULL,NULL,'per day',12000000,'Luxury sports car experience for premium lifestyle, celebrations and exclusive Bali driving.',1),
('ex-lambo','addon','Lamborghini · Professional driver',0,18000000,NULL,NULL,'per day',35000000,'Ultimate supercar experience for luxury celebrations, VIP lifestyle and special occasions.',1),
('ex-bouquet','addon','Fresh flower bouquet',0,450000,NULL,NULL,'per package',NULL,'',1),
('ex-romdecor','addon','Premium romantic room decoration',0,750000,NULL,NULL,'per package',NULL,'',1),
('ex-breaksetup','addon','Special breakfast setup',0,500000,NULL,NULL,'per package',NULL,'',1),
('ex-sunset','addon','Private sunset dinner',0,1250000,NULL,NULL,'per package',NULL,'',1),
('ex-couplephoto','addon','Couple photography session',0,1500000,NULL,NULL,'per session',NULL,'',1);
