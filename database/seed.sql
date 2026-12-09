-- Replace with a unique, strong password only in a secure setup process.
INSERT INTO analytics_admin_users (email,password_hash,role,is_active)
VALUES ('admin@example.com','$2y$12$replaceThisWithAnArgon2HashFromPasswordHash', 'admin', TRUE)
ON DUPLICATE KEY UPDATE email=email;
