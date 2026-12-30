# Aeza Manager · Hosting installation

**فارسی**

۱. بستهٔ `hosting.zip` را از بخش Assets بگیرید. روی هاست PHP 8.2 یا جدیدتر با افزونه‌های curl، pdo_sqlite، sodium، session و mbstring لازم است. برای تقویم شمسی سمت سرور intl را فعال کنید.

۲. فایل را در پوشه‌ای خصوصی استخراج کنید. ریشهٔ وب دامنه را فقط روی زیرپوشهٔ `public/` بگذارید و HTTPS را فعال کنید. در هاست با ریشهٔ ثابت، فقط محتویات `public/` را داخل `public_html/` قرار دهید و سایر فایل‌ها را در پوشهٔ والد خصوصی آن بگذارید. برای هر نصب یک مسیر مستقل در نظر بگیرید.

۳. پوشهٔ خصوصی `storage/` را کنار `src/` با دسترسی نوشتن برای PHP بسازید یا اجازه دهید برنامه آن را بسازد. سایت را باز کنید و کد فایل `storage/setup.token` را در ویزارد وارد کنید.

۴. رمز مدیر را تعیین کنید و **حتماً فایل `setup.php` را از ریشهٔ پروژه پاک کنید.** برای ارتقا فقط `public/` و `src/` را به‌روز کنید. از داده‌ها و کلید اصلی نسخهٔ پشتیبان محافظت‌شده بگیرید.

**English**

1. Download the asset ending in `-hosting.zip`. Use PHP 8.2+ with curl, pdo_sqlite, sodium, session and mbstring. Enable intl for server-side Solar Hijri dates. No Node or Composer installation is required.
2. Extract into a dedicated private directory. Serve only `public/` over HTTPS. With a fixed web root, put the contents of `public/` in `public_html/` and the remaining files in its private parent.
3. Create a private PHP-writable `storage/` beside `src/` if PHP cannot create it. Visit the site and enter the code from `storage/setup.token` in the wizard.
4. Choose an admin password and **delete `setup.php` from the project root immediately.** For upgrades, back up your data and master key securely, then replace only `public/` and `src/`.
