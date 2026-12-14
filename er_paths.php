<?php
/* =====================================================================
 *  er_paths.php — web addresses for the site's own files
 *  erBase()        "/" when the site sits at the top of public_html (Hostinger),
 *                  or "/folder/" if it ever lives inside a folder
 *  erAsset($file)  full address of a CSS / JS file with its version number,
 *                  e.g. /assets/css/ertssam.css?v=1793181648 (the number changes
 *                  when the file changes, so browsers load the new copy)
 *  Always link our own files through these, never with a typed path.
 * ===================================================================== */
if (!function_exists('erBase')) {
    function erBase(): string {
        static $base = null;
        if ($base === null) {
            $dir  = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
            $base = rtrim($dir, '/.') . '/';
            if ($base[0] !== '/') $base = '/' . ltrim($base, '/');
        }
        return $base;
    }
    function erAsset(string $file): string {
        $file = ltrim($file, '/');
        /* the version is a short fingerprint of the file's CONTENT (not its date): every
           Hostinger deploy re-copies all files with a new date, and browsers would then
           download every file again for nothing (they are kept for a year, .htaccess) */
        static $v = [];
        if (!isset($v[$file])) { $h = @hash_file('crc32b', __DIR__ . '/' . $file); $v[$file] = $h !== false ? $h : '0'; }
        return htmlspecialchars(erBase() . $file . '?v=' . $v[$file], ENT_QUOTES, 'UTF-8');
    }
}

/* ---------------------------------------------------------------------
 *  The platform's name and address: ERTSSAM / ارتسام.
 *  ONE place for the site address and the two email addresses: switching the
 *  domain is the one line ER_SITE_HOST.
 *  ER_DOC_PREFIX: the start of every certificate and invoice number ("ER").
 *  Invoices keep one counter per year, so the numbering stays in order with no gaps.
 * ------------------------------------------------------------------- */
if (!defined('ER_BRAND_EN'))      define('ER_BRAND_EN', 'ERTSSAM');
if (!defined('ER_BRAND_AR'))      define('ER_BRAND_AR', 'ارتسام');
if (!defined('ER_SITE_HOST'))     define('ER_SITE_HOST', 'ertssam.com');
if (!defined('ER_SITE_URL'))      define('ER_SITE_URL', 'https://' . ER_SITE_HOST);
if (!defined('ER_NOREPLY_EMAIL')) define('ER_NOREPLY_EMAIL', 'noreply@' . ER_SITE_HOST);   // the real sender is the mailbox in config.php (SMTP_USER)
/* The private folder OUTSIDE public_html (owner, 11 Dec 2026): the identity key (id-docs/id.key) and the encrypted
   identity documents. ONE setting: if the website folder ever moves, change only this line (or, without a push, add
   define('ERTSSAM_PRIVATE_DIR', '/full/path/ertssam-private'); to config.php, which wins). The site never makes a new key */
if (!defined('ER_PRIVATE_DIR'))   define('ER_PRIVATE_DIR', dirname(__DIR__) . '/ertssam-private');
if (!defined('ER_DOC_PREFIX'))    define('ER_DOC_PREFIX', 'ER');
if (!function_exists('erDocPrefix')) {
    function erDocPrefix(): string { $p = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ER_DOC_PREFIX)); return $p !== '' ? $p : 'ER'; }
}

/* ---------------------------------------------------------------------
 *  The platform's admin and contact email — ONE setting for the whole site.
 *  Every admin email goes here, every email to artists and buyers uses it
 *  as the reply address, and visitors see it (footer, Support, Privacy,
 *  Terms). To change it: edit ER_CONTACT_EMAIL below, or (without a code
 *  change) add define('ERTSSAM_CONTACT_EMAIL', 'new@address') to config.php.
 *  Emails are sent from the mailbox in config.php (SMTP_USER, noreply@ertssam.com).
 * ------------------------------------------------------------------- */
if (!defined('ER_CONTACT_EMAIL')) define('ER_CONTACT_EMAIL', 'contact@' . ER_SITE_HOST);
if (!function_exists('erContactEmail')) {
    function erContactEmail(): string {
        $c = defined('ERTSSAM_CONTACT_EMAIL') ? trim((string) ERTSSAM_CONTACT_EMAIL) : '';
        return filter_var($c, FILTER_VALIDATE_EMAIL) ? $c : ER_CONTACT_EMAIL;
    }
}

/* The company behind the platform, shown in every email's footer. The commercial
   registration number stays empty until it is added here (or in config.php:
   define('ERTSSAM_COMPANY_CR', '…')); while it is empty, the line is left out. */
if (!defined('ER_COMPANY_NAME')) define('ER_COMPANY_NAME', 'Elitport Company Ltd.');   // one name everywhere (owner, 12 Dec 2026)
if (!defined('ER_COMPANY_NAME_AR')) define('ER_COMPANY_NAME_AR', 'شركة إيليتبورت المحدودة');
if (!defined('ER_COMPANY_CITY')) define('ER_COMPANY_CITY', 'Saudi Arabia');   // country only, no city (owner, 21 Nov 2026)
if (!defined('ER_COMPANY_CR'))   define('ER_COMPANY_CR', '');
if (!defined('ER_COMPANY_UNN'))  define('ER_COMPANY_UNN', '7053193244');   // Unified National Number (owner, 21 Nov 2026): footer, Privacy, Terms
if (!function_exists('erCompanyCr')) {
    function erCompanyCr(): string {
        $c = defined('ERTSSAM_COMPANY_CR') ? trim((string) ERTSSAM_COMPANY_CR) : '';
        return $c !== '' ? $c : trim((string) ER_COMPANY_CR);
    }
}
