<?php
/* =====================================================================
 *  ow_paths.php — web addresses for the site's own files
 *  owBase()        "/" when the site sits at the top of public_html (Hostinger),
 *                  or "/folder/" if it ever lives inside a folder
 *  owAsset($file)  full address of a CSS / JS file with its version number,
 *                  e.g. /assets/css/oweili.css?v=1793181648 (the number changes
 *                  when the file changes, so browsers load the new copy)
 *  Always link our own files through these, never with a typed path.
 * ===================================================================== */
if (!function_exists('owBase')) {
    function owBase(): string {
        static $base = null;
        if ($base === null) {
            $dir  = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
            $base = rtrim($dir, '/.') . '/';
            if ($base[0] !== '/') $base = '/' . ltrim($base, '/');
        }
        return $base;
    }
    function owAsset(string $file): string {
        $file = ltrim($file, '/');
        /* the version is a short fingerprint of the file's CONTENT (not its date): every
           Hostinger deploy re-copies all files with a new date, and browsers would then
           download every file again for nothing (they are kept for a year, .htaccess) */
        static $v = [];
        if (!isset($v[$file])) { $h = @hash_file('crc32b', __DIR__ . '/' . $file); $v[$file] = $h !== false ? $h : '0'; }
        return htmlspecialchars(owBase() . $file . '?v=' . $v[$file], ENT_QUOTES, 'UTF-8');
    }
}

/* ---------------------------------------------------------------------
 *  The platform's name and address (owner, 10 Dec 2026: ERTSSAM → ERTSSAM / ارتسام).
 *  ONE place for the site address and the two email addresses: switching the
 *  domain is the one line OW_SITE_HOST. The old address oweili.com stays forever
 *  and sends every visitor to the same page here (.htaccess, switch OW_OLD_REDIRECT).
 *  OW_DOC_PREFIX: the start of every new certificate and invoice number ("ER" since
 *  13 Dec 2026, owner; was "OW"). Numbers already given never change, and old OW-
 *  numbers are always accepted (verify page, invoice.php). Invoices keep one counter
 *  per year whatever the prefix, so the numbering stays in order with no gaps.
 * ------------------------------------------------------------------- */
if (!defined('OW_BRAND_EN'))      define('OW_BRAND_EN', 'ERTSSAM');
if (!defined('OW_BRAND_AR'))      define('OW_BRAND_AR', 'ارتسام');
if (!defined('OW_SITE_HOST'))     define('OW_SITE_HOST', 'ertssam.com');
if (!defined('OW_OLD_HOST'))      define('OW_OLD_HOST', 'oweili.com');   // the old address, kept forever as a permanent redirect
if (!defined('OW_SITE_URL'))      define('OW_SITE_URL', 'https://' . OW_SITE_HOST);
if (!defined('OW_NOREPLY_EMAIL')) define('OW_NOREPLY_EMAIL', 'noreply@' . OW_SITE_HOST);   // the real sender is the mailbox in config.php (SMTP_USER)
/* The private folder OUTSIDE public_html (owner, 11 Dec 2026): the identity key (id-docs/id.key) and the encrypted
   identity documents. ONE setting: if the website folder ever moves, change only this line (or, without a push, add
   define('OWEILI_PRIVATE_DIR', '/full/path/oweili-private'); to config.php, which wins). The site never makes a new key */
if (!defined('OW_PRIVATE_DIR'))   define('OW_PRIVATE_DIR', dirname(__DIR__) . '/oweili-private');
if (!defined('OW_DOC_PREFIX'))    define('OW_DOC_PREFIX', 'ER');
if (!function_exists('owDocPrefix')) {
    function owDocPrefix(): string { $p = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) OW_DOC_PREFIX)); return $p !== '' ? $p : 'OW'; }
}

/* ---------------------------------------------------------------------
 *  The platform's admin and contact email — ONE setting for the whole site.
 *  Every admin email goes here, every email to artists and buyers uses it
 *  as the reply address, and visitors see it (footer, Support, Privacy,
 *  Terms). To change it: edit OW_CONTACT_EMAIL below, or (without a code
 *  change) add define('OWEILI_CONTACT_EMAIL', 'new@address') to config.php.
 *  Emails are sent from the mailbox in config.php (SMTP_USER, noreply@ertssam.com).
 * ------------------------------------------------------------------- */
if (!defined('OW_CONTACT_EMAIL')) define('OW_CONTACT_EMAIL', 'contact@' . OW_SITE_HOST);
if (!function_exists('owContactEmail')) {
    function owContactEmail(): string {
        $c = defined('OWEILI_CONTACT_EMAIL') ? trim((string) OWEILI_CONTACT_EMAIL) : '';
        return filter_var($c, FILTER_VALIDATE_EMAIL) ? $c : OW_CONTACT_EMAIL;
    }
}

/* The company behind the platform, shown in every email's footer. The commercial
   registration number stays empty until it is added here (or in config.php:
   define('OWEILI_COMPANY_CR', '…')); while it is empty, the line is left out. */
if (!defined('OW_COMPANY_NAME')) define('OW_COMPANY_NAME', 'Elitport Company Ltd.');   // one name everywhere (owner, 12 Dec 2026)
if (!defined('OW_COMPANY_NAME_AR')) define('OW_COMPANY_NAME_AR', 'شركة إيليتبورت المحدودة');
if (!defined('OW_COMPANY_CITY')) define('OW_COMPANY_CITY', 'Saudi Arabia');   // country only, no city (owner, 21 Nov 2026)
if (!defined('OW_COMPANY_CR'))   define('OW_COMPANY_CR', '');
if (!defined('OW_COMPANY_UNN'))  define('OW_COMPANY_UNN', '7053193244');   // Unified National Number (owner, 21 Nov 2026): footer, Privacy, Terms
if (!function_exists('owCompanyCr')) {
    function owCompanyCr(): string {
        $c = defined('OWEILI_COMPANY_CR') ? trim((string) OWEILI_COMPANY_CR) : '';
        return $c !== '' ? $c : trim((string) OW_COMPANY_CR);
    }
}
