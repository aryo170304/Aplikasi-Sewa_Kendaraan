USE d2ftrans;
ALTER TABLE users CHANGE password_hash password VARCHAR(255) NOT NULL;
UPDATE users SET password='password' WHERE email='admin@d2ftrans.test';
