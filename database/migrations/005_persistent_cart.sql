CREATE TABLE IF NOT EXISTS cart_items (
 user_id INT NOT NULL, variant_id INT NOT NULL, quantity INT NOT NULL,
 PRIMARY KEY(user_id,variant_id), FOREIGN KEY(user_id) REFERENCES users(id),
 FOREIGN KEY(variant_id) REFERENCES variants(id), CHECK(quantity BETWEEN 1 AND 99)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
