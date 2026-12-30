USE d2ftrans;
ALTER TABLE reservations MODIFY status ENUM('pending_payment','confirmed','cancelled','completed','rented','waiting_approval') NOT NULL DEFAULT 'waiting_approval';
