# Our Blossoms of Hope Kenya

Website for Our Blossoms of Hope Kenya (OBOHK): a non-profit that empowers girls from Kibera, Turkana and the Maasai community through basketball, football, trauma healing, academic support and fully funded scholarships.

## Structure

```
obohk.com/                    <- upload the CONTENTS of this folder to your hosting (public_html)
  index.html                  the website (single page)
  admin/                      gallery admin (PHP): upload / edit / reorder / delete photos
  data/gallery.json           list of gallery photos (written by the admin)
  uploads/gallery/            photos uploaded through the admin
  assets/css/style.css
  assets/js/main.js           navigation, sliders, gallery, contact & newsletter forms
  assets/img/                 photos, logo, favicons, social share image
  assets/vendor/              Bootstrap, AOS, Swiper, GLightbox, Isotope, PureCounter, icon fonts
  robots.txt, sitemap.xml, site.webmanifest
```

## Hosting requirements

Any shared hosting with **PHP 8.1 or newer** (cPanel hosting from Truehost, HostPinnacle, Safaricom, Hostinger, Namecheap, etc.). The PHP **GD** extension (on by default almost everywhere) is used to resize photos and strip their GPS data.

## Going live checklist

1. Upload everything inside `obohk.com/` to `public_html`.
2. Make sure these folders are writable by PHP (cPanel File Manager → permissions **755**, or 775 if uploads fail):
   `data/`, `uploads/gallery/`, `admin/storage/`
3. **Straight away** open `https://obohk.com/admin/` and create the admin username and password.
   The setup screen only appears until an account exists, so do this before telling anyone the site is up.
4. Enable HTTPS (free "AutoSSL" / Let's Encrypt in cPanel).
5. Send one test message through the contact form, then click the activation link FormSubmit emails to `aubreyyholladay01@gmail.com`.
6. Add the site to [Google Search Console](https://search.google.com/search-console) and submit `https://obohk.com/sitemap.xml`.

If the site ends up on a different domain, replace `https://obohk.com/` in `index.html` (canonical, og:/twitter: tags, structured data), `robots.txt` and `sitemap.xml`.

## Gallery admin

Go to `/admin/`, log in, then:

- **Add photos**: choose (or drag in) one or more photos, optionally give them a title, pick Basketball / Football / Community, click Upload.
  Photos are resized to max 1600px and their hidden location (GPS) data is removed.
- **Edit**: change the title, category or the description used by Google and screen readers, then Save.
- **Reorder**: the arrows move a photo up/down; the website shows photos in this order.
- **Delete**: removes the photo from the gallery (and deletes uploaded files from the server).

Forgot the password? Delete `admin/storage/auth.php` on the server, then open `/admin/` to create a new account.

Security built in: hashed passwords, login lockout after 5 wrong tries (15 min), CSRF protection, 2-hour auto logout, uploads checked and re-encoded as images, and nothing in `uploads/` can run as code.

## Running locally

```
cd obohk.com
php -S localhost:8000        # full site incl. admin (needs PHP installed)
# or, without the admin:
python -m http.server 8000
```

## Contact & newsletter forms

Both forms are sent through [FormSubmit](https://formsubmit.co) to the address set in `FORM_EMAIL` near the bottom of `assets/js/main.js`.
The **first** submission after going live triggers an activation email to that inbox. Click the link in it once and all later messages are delivered.

## Credits

Designed by [Benson Mogambi - Solfa Tech](https://www.linkedin.com/in/benson-mogambi-a5b201213)
