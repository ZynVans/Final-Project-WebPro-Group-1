-- Remove Telegram-specific field from installations that applied the old 004 migration.
-- due_reminder_sent_at is retained and used by the email reminder job.
ALTER TABLE users DROP COLUMN telegram_chat_id;
