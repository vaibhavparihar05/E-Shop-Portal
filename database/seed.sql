-- Demo catalog seed. Product names/prices carried over from the v1 capstone
-- (INR, GST-inclusive) and extended so every category has stock.
-- Users are seeded separately by database/seed.php so passwords are
-- hashed at runtime — no plaintext or precomputed hashes in SQL.
INSERT INTO categories (id, name, slug) VALUES
    (1, 'Mobile', 'mobile'),
    (2, 'TV', 'tv'),
    (3, 'Laptop', 'laptop'),
    (4, 'Accessories', 'accessories')
ON DUPLICATE KEY UPDATE name = VALUES(name), slug = VALUES(slug);

INSERT INTO products (category_id, name, brand, description, price, stock, is_featured) VALUES
    (1, 'iPhone 15 Pro', 'Apple', 'Titanium body, A17 Pro chip, 48MP main camera and USB-C. Demo listing.', 129900, 12, 1),
    (1, 'Samsung Galaxy S24', 'Samsung', 'Galaxy AI features, 120Hz AMOLED display and triple camera. Demo listing.', 74999, 20, 1),
    (1, 'OnePlus 12', 'OnePlus', 'Snapdragon flagship performance with fast charging and Hasselblad-tuned cameras. Demo listing.', 64999, 15, 1),
    (1, 'Poco X5', 'Poco', 'Value 5G phone with 120Hz AMOLED display for everyday use. Demo listing.', 16999, 40, 0),
    (2, 'Sony Bravia 55', 'Sony', '55-inch 4K Google TV with Dolby Vision and immersive sound. Demo listing.', 72990, 8, 1),
    (2, 'Samsung QLED 65', 'Samsung', '65-inch QLED 4K smart TV with vivid colour and gaming features. Demo listing.', 119990, 6, 1),
    (2, 'LG OLED 55', 'LG', '55-inch OLED evo 4K TV with perfect blacks and 120Hz refresh. Demo listing.', 109990, 7, 1),
    (3, 'HP Pavilion 15', 'HP', '15.6-inch laptop for study and office work with SSD storage. Demo listing.', 58990, 10, 1),
    (3, 'Lenovo IdeaPad Slim 3', 'Lenovo', 'Slim everyday laptop with fast SSD and long battery life. Demo listing.', 42990, 14, 0),
    (3, 'Apple MacBook Air M2', 'Apple', 'Thin and light MacBook Air with Apple M2 chip. Demo listing.', 99900, 9, 1),
    (4, 'boAt Airdopes 141', 'boAt', 'True-wireless earbuds with low-latency mode. Demo listing.', 1299, 120, 0),
    (4, 'Mi 20000mAh Power Bank', 'Mi', '20000mAh power bank with fast charging for phones and tablets. Demo listing.', 1499, 90, 0),
    (4, 'Logitech M331 Silent Mouse', 'Logitech', 'Wireless silent-click mouse for work and study. Demo listing.', 995, 75, 0)
ON DUPLICATE KEY UPDATE name = VALUES(name);
