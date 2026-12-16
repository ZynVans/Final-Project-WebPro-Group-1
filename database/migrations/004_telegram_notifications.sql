-- Telegram notifications for lab-loans. Apply once to an existing database.
ALTER TABLE users ADD COLUMN telegram_chat_id VARCHAR(64) NULL UNIQUE;
ALTER TABLE loans ADD COLUMN due_reminder_sent_at DATETIME NULL;
