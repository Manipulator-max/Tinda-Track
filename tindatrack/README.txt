TindaTrack - E-Commerce System with Seasonal Sales Forecasting (PHP + MySQL)

An online store for one small local store. Customers browse products, add them to a cart
and place pickup or delivery orders (cash). The owner and employees manage products and
orders. The owner sees sales reports and a monthly demand forecast for each product.
Stock quantities are not tracked: each product only has an In stock / Out of stock switch.

SET UP (XAMPP)
1. Copy this whole folder (tindatrack) into xampp/htdocs/.
2. Start Apache and MySQL in the XAMPP control panel.
3. In phpMyAdmin, open the SQL tab and run database.sql. It makes the tindatrack database
   and adds 6 starter products (SN-001 to SN-006) with no pictures.
   - Database already exists? Open any TindaTrack page once (it upgrades the tables),
     then run seed_products.sql to add the 6 starter products.
   - upgrade_roles.sql is only for an old database that has no admin/employee/customer roles.
4. For .xlsx imports, turn on extension=zip in php.ini and restart Apache.
5. Open http://localhost/tindatrack/
XAMPP needs no settings file: without a .env file the app uses localhost, database
tindatrack, user root and no password, the same as before.

ONLINE HOSTING (free PHP host or school server)
  See the deployment guide (TindaTrack_Deployment_Guide.docx) for the full steps. In short:
  1. Create a MySQL database in the hosting control panel and write down its host, name,
     user and password.
  2. Upload the files of this folder (not the folder itself, unless you want /tindatrack/
     in the address) to the web folder (htdocs or public_html).
  3. Copy .env.example to .env on the server and put in the database details. Or set the
     same names as environment variables if the host has a page for that.
  4. Open the site. On an empty database the tables and the 6 starter products are made
     automatically from database.sql (no CREATE DATABASE needed), then the owner setup
     page opens.
  5. Make sure the uploads folder is writable (permission 755) so pictures can be saved.

SETTINGS (.env file or environment variables)
  DB_HOST   database server       default localhost
  DB_PORT   database port         default 3306
  DB_NAME   database name         default tindatrack
  DB_USER   database user         default root
  DB_PASS   database password     default empty
  APP_DEBUG 1 shows database errors to every visitor (default 0; localhost always sees them)
  Order: a real environment variable wins, then the .env file, then the default.
  .env holds the password: it is in .gitignore and .htaccess blocks it from the browser.
  Never commit it, never put it in the documentation. Commit .env.example instead.
Bootstrap, Chart.js and the two QR code libraries are in the assets folder, so the pages
work without internet.

FIRST RUN: OWNER SETUP
  When the database has no owner yet, every page opens "Set up the owner account".
  Enter the owner's name, username and password (8 or more characters). The page then
  closes for good and you log in at login.php?as=admin. Do this right after installing.
  There is no default admin/admin123 account.
  Upgrading an older database? Its accounts are kept, so if it still has admin/admin123,
  log in and change that password on the Import Excel or CSV page right away.
  Employees and other owners are added by the owner on the Staff page.

LINKS
  Customer   login.php                register.php (customers can register themselves)
  Employee   login.php?as=employee    (account made by the owner on the Staff page)
  Owner      login.php?as=admin       (first owner: setup.php, only once)
  Anyone     privacy.php              (privacy notice)
  Staff      pickup.php               (scan pickup QR, owner and employees)

QR CODE PICKUP (emerging technology)
  Every pickup order gets a QR code. The customer sees it on My orders, with the same code
  in text under it, like TT-12-AB12CD34EF (order 12). It shows while the order is pending,
  accepted or ready.
  The last part of the code is a signature (HMAC-SHA256 of the order id with a secret key
  that the app makes and keeps in the settings table, column qr_secret). A customer cannot
  change the order number in a code, because the signature then no longer matches.
  At the counter, an owner or employee opens "Scan pickup QR" and:
    - Start camera: scans the QR code live. The browser only allows the camera on
      localhost or HTTPS, so this works on the store computer (http://localhost/...).
    - Scan a photo: on a phone that opens the store over Wi-Fi (http://192.168.x.x/...),
      this takes a picture with the phone camera and reads the QR code from it.
    - Type the code: if there is no camera.
  The order shows with the customer name, items and total. Press "Mark ready", or
  "Complete order" when the customer has paid and has the items. Completing adds the order
  to the sales, the same as on the Orders page.
  Libraries (in assets, with their license files):
    qrcode.js   QR Code Generator for JavaScript 2.0.4 by Kazuhiko Arase (MIT license,
                LICENSE-qrcode-generator.txt) - draws the QR code
    jsQR.js     jsQR 1.4.0 (Apache License 2.0, LICENSE-jsqr.txt) - reads the QR code

DATA PRIVACY (Data Privacy Act of 2012, RA 10173)
  - Privacy notice (privacy.php): what the store collects, why, how long it is kept, and the
    customer's rights. Linked from the log in page, the register page and every menu.
    It uses the store name from Theme and logo. Edit privacy.php to add the store's contact
    details if needed.
  - Consent: register.php has a required box "I have read the privacy notice and agree".
    The date and time is saved in users.consent_at. Customers made before this version see
    an "I have read and agree" button on My information. Staff accounts do not need it.
  - My information (customers):
      Download my data (JSON): name, username, contact, consent date, all orders with items,
      and the customer's activity log. The password hash is never included.
      Delete my account: needs the current password. Not allowed while the customer has a
      pending, accepted or ready order. It deletes the user row and the customer's failed
      log in records. Past orders are kept for the sales reports and forecast but
      anonymized: orders.user_id becomes empty (NULL) and the delivery address is cleared.
      Activity log lines are kept without the user. The Orders page shows these orders as
      "Deleted customer".

SECURITY
  - Passwords are hashed. Every form has a token against forged posts.
  - 5 wrong passwords in 10 minutes for the same username and computer locks that log in
    for 10 minutes.
  - The session cookie is httponly and SameSite=Lax, and Secure (HTTPS only) when the site
    is opened with https://.
  - Database settings come from .env or environment variables, not from the code.
  - .htaccess blocks .env and the .sql files from the browser, and uploads/.htaccess stops
    any script in the uploads folder from running.
  - If the database cannot be reached, visitors see a short message; the error details
    show only on localhost or with APP_DEBUG=1.
  - Changing a password (owner on the Import page, customer on My information) needs the
    current password.
  - A cart or order line can have 1 to 999 of an item.
  - Pickup QR codes are signed (see QR CODE PICKUP). Only the owner and employees can
    open the scan page. Deleting an account needs the current password.

PRODUCTS
  Owner and employees add and edit products on the Products page. The owner can Archive a
  product: it disappears from the shop and the forecast, but its past sales stay in the
  reports. Archived products are listed at the bottom of the Products page with Restore.
  Pictures: edit a product and choose an image, or use "Import item images" (files named by
  stock number, like SN-001.jpg). The starter products come without pictures.

SAMPLE DATA (sample_data folder)
  past_sales.csv (same rows in past_sales.xlsx) has 3 full years (36 months) of sales for
  the 6 starter products, ending November 2026:
    - Notebook, Ballpen, Crayons peak at school opening (June to August)
    - Christmas lights peak in November and December
    - Instant noodles and Soft drink change a little through the year
    - about 4% growth a year and small random changes
  To load it: log in as the owner, open "Import Excel or CSV", and in
  "2. Import past sales" choose past_sales.csv (or .xlsx) and press Save.
  The starter products must exist first (database.sql or seed_products.sql, or import
  goods.csv in "1. Import goods").
  Made a mistake? Use "Remove last import" or "Remove all imported sales" on the same page.
  New data ending last month: run  php make_sample_data.php  in the sample_data folder
  (XAMPP: C:\xampp\php\php.exe make_sample_data.php). It rewrites past_sales.csv.
  Import file columns:
    goods:  stock_no,name,category,price,quality  (an old "stock" column is ignored)
    sales:  date,stock_no,qty,price  (date like 2025-06-15 or 6/15/2025; no future dates)

WHAT THE FORECAST DOES
  For each product the system totals the units sold per month. It needs at least 36 months
  (three years) of sales before it shows a forecast. The seasonal index for a month is that
  month's average sales divided by the average of all months (1.8 means 80% more than usual).
  Expected demand = average of the last 12 months x seasonal index.
  Example: ballpens average 100 a month and June's index is 1.8, so June demand is 180.
  Forecast error: the last 12 months are held out, predicted from the older months, and
  compared with what really sold. Error = total absolute error / total actual sales.
  The Forecast page shows this number for the chosen item. Forecasts are suggestions,
  not guarantees: the seller decides what to buy.

  Years of history (Forecast page): pick Last 2 years, Last 3 years (default, as in the
  proposal), Last 4 years or All years. The table, the chart, the forecast and the forecast
  error then use only those years. The forecast needs every month of the chosen years
  (2 years = 24 months, 3 years = 36, 4 years = 48; All years = at least 36). If the item
  has fewer, the page says how many months are missing instead of forecasting.
  The dashboard and Past years analysis pages always use the last 3 years.

  Checking by hand (Forecast page): under the chart, a table shows the exact units sold per
  month (rows) for each year (columns), the same-month average and the seasonal index for
  each month. Below it, four numbered steps show the overall monthly average, the seasonal
  index of the chosen month, the recent 12-month average (with the 12 numbers added up) and
  the final forecast, so every number can be checked with a calculator.

DATABASE CHANGES IN VERSION 3 (deployment)
  - Database host, port, name, user and password come from environment variables or a
    .env file (see SETTINGS). XAMPP defaults are unchanged. New .env.example and .gitignore.
  - Session cookie is Secure on HTTPS.
  - Empty database: tables are made automatically from database.sql, so hosting accounts
    with a fixed database name work without editing SQL.
  - MySQL uses Philippine time (+08:00) like PHP, also on hosts set to UTC.
  - Clear message when the uploads folder is not writable.
  - .htaccess files: block .env and .sql, no scripts in uploads, optional HTTPS redirect.
  - Friendly database connection error that never shows the password.

CHANGES IN VERSION 2
  New database: database.sql already has them.
  Existing database: nothing to run. Open any TindaTrack page once and config.php adds:
    users.consent_at      DATETIME NULL         (when the customer agreed to the privacy notice)
    settings.qr_secret    CHAR(64)              (secret key for pickup QR codes, made on first use)
    orders.user_id        now allows NULL       (orders of deleted accounts)

CHANGES IN VERSION 2
  - QR code pickup: QR code on each pickup order (My orders) and a "Scan pickup QR" page
    for the owner and employees (camera, photo or typed code) to mark the order ready or
    completed. Employee dashboard has a "Scan pickup QR" button.
  - Privacy notice page, required consent box on register, consent date saved.
  - My information: download my data (JSON) and delete my account (orders kept anonymized).
  - Order status changes (Orders page and Scan pickup QR) share one function, set_status()
    in config.php.

CHANGES IN VERSION 1
  - Stock quantities removed (out of scope in the proposal). The In stock / Out of stock
    switch stays. The goods import no longer needs a stock column.
  - "Inventory" menu renamed to "Products".
  - Products are archived instead of deleted, so sales history is kept.
  - Owner and employee self-registration and registration codes removed (codes.php is gone).
    First owner is made on the one-time setup page. No default admin/admin123.
  - Log in rate limit, httponly + SameSite session cookie, current password needed to
    change a password, quantities limited to 1 to 999.
  - Bootstrap 5.3.3 and Chart.js 4.4.1 are included in assets (no internet needed).
  - Forecast needs 36 months (three years) instead of 24. The error is labeled
    "Forecast error" with how it is calculated.
  - New sample data: sample_data/past_sales.csv and past_sales.xlsx.
  - Forecast page: units-per-month table with averages and seasonal indexes, step-by-step
    calculation, and a "years of history" choice (2, 3, 4 or all years).
