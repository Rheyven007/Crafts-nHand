CREATE TABLE IF NOT EXISTS system_support_threads (
 id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, session_hash CHAR(64) NOT NULL,
 name VARCHAR(100) NOT NULL, email VARCHAR(190) NULL, subject VARCHAR(150) NOT NULL DEFAULT 'System concern',
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id), INDEX(session_hash), INDEX(user_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS system_support_messages (
 id INT AUTO_INCREMENT PRIMARY KEY, thread_id INT NOT NULL, sender_id INT NULL, is_staff BOOLEAN NOT NULL DEFAULT 0,
 body TEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(thread_id) REFERENCES system_support_threads(id), FOREIGN KEY(sender_id) REFERENCES users(id), INDEX(thread_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS system_support_reads (
 thread_id INT NOT NULL, reader_key VARCHAR(70) NOT NULL, message_id INT NOT NULL DEFAULT 0,
 PRIMARY KEY(thread_id,reader_key), FOREIGN KEY(thread_id) REFERENCES system_support_threads(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS stock_alerts (user_id INT NOT NULL,variant_id INT NOT NULL,sent_at DATETIME NULL,PRIMARY KEY(user_id,variant_id),FOREIGN KEY(user_id) REFERENCES users(id),FOREIGN KEY(variant_id) REFERENCES variants(id)) ENGINE=InnoDB;
