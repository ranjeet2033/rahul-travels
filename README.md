# TTIG (Tourist Trade Interest Guild)

Responsive PHP site for the Tourist Trade Interest Guild (TTIG). It includes the guild overview, work, leadership, membership information, membership directory, online application form, admin portal, and contact details. The original five-page application is available as a PDF download.

## Run on XAMPP

Start Apache and open http://localhost/rahul-travels/. The PHP site uses local assets and requires no database or Composer installation.

## Run with PHP

From this project directory, run `php -S 127.0.0.1:8000 router.php` and open http://127.0.0.1:8000/.

## Update content

- Edit `ttig-content.php` for the navigation, guild profile, leadership, activities and membership requirements.
- Edit `index.php` for the page templates, office contact information and fee notice.
- Edit `assets/ttig.css` for site styling.
- Replace `assets/ttig-membership-application.pdf` when TTIG issues a revised form. Update the membership page once TTIG confirms the entrance fee.

The earlier taxi demo files remain in the project directory. The public entry point now serves TTIG. The membership page directs applicants to the guild office for submission of signed paperwork.
