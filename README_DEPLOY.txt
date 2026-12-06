========================================================================
  BEST TOURS IN EGYPT (DAMAS TRAVEL) — DEPLOYMENT GUIDE
  Vercel Preview -> Hostinger Live Production
========================================================================

CONTENTS OF THIS PACKAGE:
1. index.html    -> Full Website + Admin Dashboard (all 114 clean records)
2. site-data.json -> Clean JSON database (Packages, Cruises, Day Tours, Pages)
3. api.php       -> Secure PHP backend for Hostinger (saves edits + uploads photos + rebuilds sitemap.xml)
4. sitemap.xml   -> SEO Sitemap for Google Search Console
5. .htaccess     -> Apache/LiteSpeed security & caching rules for Hostinger
6. vercel.json   -> Configuration for instant preview on Vercel

------------------------------------------------------------------------
STEP 1: TEST ONLINE ON VERCEL (2 MINUTES)
------------------------------------------------------------------------
1. Create a free account at https://vercel.com (or drag & drop the extracted folder
   into Vercel CLI / GitHub repository).
2. Open your live Vercel preview URL.
3. To enter the Admin Dashboard:
   - Click the small lock icon (🔒) at the bottom-right of the footer (or press Alt + A).
   - Username: admin
   - Password: Damas@2026
4. Inside Admin Dashboard, click "اختيار فولدر clean_uploads" and pick the clean_uploads
   folder from your PC to preview all 142 authentic images live!

------------------------------------------------------------------------
STEP 2: GO LIVE ON HOSTINGER (besttoursinegypt.com)
------------------------------------------------------------------------
1. Log into Hostinger hPanel -> File Manager -> open `public_html`.
2. Backup & remove all old WordPress files (`wp-admin`, `wp-includes`, old `.php` files)
   so zero malware remains.
3. Upload all 6 files from this package (`index.html`, `site-data.json`, `api.php`,
   `sitemap.xml`, `.htaccess`, `vercel.json`) directly into `public_html`.
4. Upload your clean `wp-content` folder (from `clean_uploads/wp-content`) into `public_html`
   so the path is `public_html/wp-content/uploads/2018/...` and `2019/...`.
5. Log in via the footer lock icon (🔒) on your live domain:
   - The Admin Panel will automatically show: "متصل بسيرفر Hostinger (حفظ مباشر + رفع صور)".
   - Go to "بيانات الدخول" tab and change the default password immediately.
