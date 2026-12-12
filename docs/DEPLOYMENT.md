# Putting CSMS online

CSMS runs on any web host with **PHP 8.1 or newer**, **MySQL or MariaDB**, and **Apache** (for the `.htaccess` protection). Most free and cheap PHP hosts qualify, for example InfinityFree, AwardSpace or a Hostinger plan. The steps below work on any of them.

## 1. Create the database

1. In your hosting control panel, create a MySQL database.
2. Write down four values from that page: **host**, **database name**, **username** and **password**.
3. Open the host's **phpMyAdmin** and select your new database on the left. Then use **Import** to import `database/csms_ws101.sql` as it is.

## 2. Add your settings

1. Copy `config/local.example.php` to `config/local.php`.
2. Fill in the values from step 1:
   ```php
   return [
       'DB_HOST'      => 'sql123.your-host.com',
       'DB_PORT'      => '3306',
       'DB_NAME'      => 'your_database_name',
       'DB_USER'      => 'your_database_user',
       'DB_PASS'      => 'your_database_password',
       'APP_BASE_URL' => '',
       'FORCE_HTTPS'  => '1',
   ];
   ```
   - **APP_BASE_URL:** leave it as `''` when the app is the whole site (`https://yoursite.com/`). Use `'/csms_ws101'` when it lives in a subfolder.
   - **FORCE_HTTPS:** set it to `'1'` only **after** SSL is active on your domain (most hosts offer free SSL in the control panel). Until then, use `'0'`.

`config/local.php` is never sent to browsers, because the `config/` folder is blocked by `.htaccess`. Your local XAMPP copy keeps working without this file.

## 3. Upload the files

Upload the **contents** of the `csms_ws101` folder to the host's web folder (usually `htdocs/` or `public_html/`), using the host's File Manager or an FTP client such as FileZilla. Include every `.htaccess` file.

Make sure `logs/`, `uploads/` and `uploads/proofs/` are writable. Permission `755` usually works.

## 4. Secure the live site

1. Log in as `admin` / `Admin@123` and **change the password right away** on the Profile page. The demo passwords are published in the README.
2. Change or delete the demo technician accounts (`joshua`, `rexter`) on the Users page.
3. New technicians register themselves, then you approve them on the **Users** page.

## 5. Check that it works

| Check | Expected |
|---|---|
| Open `https://yoursite.com/` | Welcome page with the CSMS design |
| Log in as admin | Dashboard loads |
| Open `https://yoursite.com/database/csms_ws101.sql` | **403 Forbidden** |
| Open `https://yoursite.com/config/local.php` | **403 Forbidden** |
| Upload a proof photo on a ticket | The photo appears in the ticket's proof gallery |

## Making a ZIP to submit or share

Do not zip the project folder by hand. It holds `config/local.php` with the live database password, plus logs and uploaded photos. Commit your work, then build the ZIP from Git, which leaves out every ignored file (`config/local.php`, `.env` files, logs, uploads):

```
git archive --format=zip -o ../csms_ws101.zip HEAD
```

Check it before sending: `unzip -l ../csms_ws101.zip | grep -i "local.php\|\.env"` should list only `config/local.example.php`.

## Upload size on hosting

The proof form shows the real upload limit. It uses the smaller of the app's own limit (5 MB photos, 25 MB videos) and the host's PHP limit. Free hosts often allow only around 10 MB per file, so record short videos, or upload them in 720p.

## Troubleshooting

| Problem | Fix |
|---|---|
| "We cannot reach the database right now" | Check the four DB values in `config/local.php`. The host name is **not** `localhost` on most free hosts. |
| Pages show no styling, or links go to the wrong place | Set `APP_BASE_URL` to the folder the app is in, or to `''` when it is at the domain root. |
| Redirect loop after enabling `FORCE_HTTPS` | SSL is not active yet. Set `FORCE_HTTPS` to `'0'` until it is. |
| 500 error right after upload | The host may not allow `Options` in `.htaccess`. Remove the `Options -Indexes` line from the root `.htaccess` and from `uploads/.htaccess`. |
| Uploads fail | Make `uploads/proofs/` writable (755). |
