# In A Pickle

Pickleball court booking and open play app built with PHP and MySQL.

## Local setup
1. Import `schema.sql` into MySQL (creates the `courtside` database and sample data).
2. Update `config.php` if your MySQL credentials or timezone differ.
3. Run under XAMPP (`htdocs/InAPickle`) or PHP's built-in server (`php -S localhost:8000`).
4. Make sure `uploads/` is writable for venue/court photos and user avatars.

Demo accounts (password: `password`):
- Manager: `manager@demo.test`
- Players: `player@demo.test`, `ben@demo.test`

## Notes
- If you already imported an older version of the database, run `migration.sql` once in phpMyAdmin.
- To customize the login/signup background, drop a `login-bg.jpg`, `login-bg.png`, or `login-bg.webp` inside `assets/`. Otherwise `assets/login-bg.svg` is used.
