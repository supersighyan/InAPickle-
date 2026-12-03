# In A Pickle

Various sports court booking and open play app built with PHP and MySQL.

## Local setup
1. Import `schema.sql` into MySQL (creates the `courtside` database and sample data).
2. Update `config.php` if your MySQL credentials or timezone differ.
3. Run under XAMPP (`htdocs/InAPickle`) or PHP's built-in server (`php -S localhost:8000`).
4. Make sure `uploads/` is writable for venue/court photos and user avatars.

Demo accounts (password: `password`):
- Manager: `manager@demo.test`
- Players: `player@demo.test`, `ben@demo.test`
