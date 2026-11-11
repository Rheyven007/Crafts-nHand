CREATE TABLE IF NOT EXISTS chat_threads (
 id INT AUTO_INCREMENT PRIMARY KEY, customer_id INT NOT NULL, product_id INT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(customer_id) REFERENCES users(id), FOREIGN KEY(product_id) REFERENCES products(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS chat_messages (
 id INT AUTO_INCREMENT PRIMARY KEY, thread_id INT NOT NULL, sender_id INT NOT NULL,
 body TEXT NOT NULL, image_key VARCHAR(40) NULL, image_mime VARCHAR(30) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(thread_id) REFERENCES chat_threads(id), FOREIGN KEY(sender_id) REFERENCES users(id), INDEX(thread_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS chat_reads (
 thread_id INT NOT NULL, user_id INT NOT NULL, message_id INT NOT NULL DEFAULT 0,
 PRIMARY KEY(thread_id,user_id), FOREIGN KEY(thread_id) REFERENCES chat_threads(id), FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB;
