<?php
/* =====================================================================
 *  footer.php — the same footer on every public page
 *  Include just before </body>:  <?php include __DIR__ . '/footer.php'; ?>
 *  Social links: add the real account addresses below — an icon only
 *  shows once its address is filled in (no empty or pretend links).
 * ===================================================================== */
$OW_SOCIAL = [
    'instagram' => '',   // e.g. https://www.instagram.com/oweili
    'x'         => '',   // e.g. https://x.com/oweili
    'tiktok'    => '',   // e.g. https://www.tiktok.com/@oweili
];
$owSocialIcons = [
    'instagram' => ['Instagram', '<path d="M12 2.2c3.2 0 3.6 0 4.9.07 1.17.05 1.8.25 2.23.41.56.22.96.48 1.38.9.42.42.68.82.9 1.38.16.42.36 1.06.41 2.23.06 1.27.07 1.65.07 4.86s0 3.6-.07 4.86c-.05 1.17-.25 1.8-.41 2.23a3.7 3.7 0 0 1-.9 1.38c-.42.42-.82.68-1.38.9-.42.16-1.06.36-2.23.41-1.27.06-1.65.07-4.86.07s-3.6 0-4.86-.07c-1.17-.05-1.8-.25-2.23-.41a3.7 3.7 0 0 1-1.38-.9 3.7 3.7 0 0 1-.9-1.38c-.16-.42-.36-1.06-.41-2.23C2.2 15.6 2.2 15.2 2.2 12s0-3.6.07-4.86c.05-1.17.25-1.8.41-2.23.22-.56.48-.96.9-1.38.42-.42.82-.68 1.38-.9.42-.16 1.06-.36 2.23-.41C8.4 2.2 8.8 2.2 12 2.2zm0 3.13A6.67 6.67 0 1 0 18.67 12 6.67 6.67 0 0 0 12 5.33zm0 11A4.33 4.33 0 1 1 16.33 12 4.33 4.33 0 0 1 12 16.33zm6.93-11.2a1.56 1.56 0 1 1-1.56-1.55 1.56 1.56 0 0 1 1.56 1.55z"/>'],
    'x'         => ['X', '<path d="M18.9 2H22l-7.5 8.6L23 22h-6.9l-5.4-7-6.2 7H1.4l8-9.2L1 2h7l4.9 6.5L18.9 2zm-2.4 18h1.9L7.6 4H5.6l10.9 16z"/>'],
    'tiktok'    => ['TikTok', '<path d="M16.6 2h-3.4v13.6a2.9 2.9 0 1 1-2.9-2.9c.3 0 .6 0 .9.1V9.3a6.3 6.3 0 1 0 5.4 6.3V8.7a7.9 7.9 0 0 0 4.6 1.5V6.8a4.6 4.6 0 0 1-4.6-4.8z"/>'],
];
if (!function_exists('owLogoMark')) {
    function owLogoMark(int $size = 24): void {
        echo '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><g style="fill:var(--color-primary)">'
           . '<path d="M11 1A10 10 0 0 0 1 11h10z"/><path d="M13 1v10h10A10 10 0 0 0 13 1z"/>'
           . '<path d="M1 13a10 10 0 0 0 10 10V13z"/><path d="M13 13v10a10 10 0 0 0 10-10z"/></g></svg>';
    }
}
$owFt = fn(string $en, string $ar) => '<span class="bi-en" lang="en">' . htmlspecialchars($en, ENT_QUOTES, 'UTF-8') . '</span><span class="bi-ar" lang="ar">' . htmlspecialchars($ar, ENT_QUOTES, 'UTF-8') . '</span>';
?>
<footer class="ow-footer">
  <?php /* Compact footer (owner, 24 Nov 2026): small text and logo, few lines. Links already in the top menu
           (Home logo, Terms, Contact, Gifts) are not repeated here. The company line, the email and the
           hidden badge place stay (required by law). */ ?>
  <div class="ow-footer-in">
    <span class="ow-footer-brand" aria-label="ERTSSAM · ارتسام"><?php owLogoMark(16); ?>ERTSSAM</span>
    <nav aria-label="Footer · روابط الموقع">
      <ul class="ow-footer-links">
        <li><a href="about.php"><?= $owFt('About', 'من نحن') ?></a></li>
        <li><a href="privacy.php"><?= $owFt('Privacy', 'الخصوصية') ?></a></li>
        <?php /* the art institute sign-up, only while Art Institutes is switched on (owner, 28 Nov 2026) */
        $owInstJoin = false; try { require_once __DIR__ . '/gallery_lib.php'; $owInstJoin = owPartOn('courses'); } catch (Throwable $e) {}
        if ($owInstJoin): ?><li><a href="register_institute.php"><?= $owFt('Join as an art institute', 'انضم كمعهد فني') ?></a></li><?php endif; ?>
      </ul>
    </nav>
    <a class="ow-footer-mail" href="mailto:<?= htmlspecialchars(owContactEmail(), ENT_QUOTES, 'UTF-8') ?>" dir="ltr"><?= htmlspecialchars(owContactEmail(), ENT_QUOTES, 'UTF-8') ?></a>
    <?php $owSocialSet = array_filter($OW_SOCIAL, fn($u) => preg_match('#^https://#', $u)); if ($owSocialSet): ?>
      <div class="ow-footer-social">
        <?php foreach ($owSocialSet as $k => $url): ?>
          <a href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" aria-label="<?= $owSocialIcons[$k][0] ?> · ERTSSAM"><svg viewBox="0 0 24 24" aria-hidden="true"><?= $owSocialIcons[$k][1] ?></svg></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <?php $owUnn = defined('OW_COMPANY_UNN') ? OW_COMPANY_UNN : '7053193244'; /* legal company line (owner, 21 Nov 2026) */ ?>
  <div class="ow-footer-copy"><span><?= $owFt('© ' . date('Y') . ' ERTSSAM · The home of real art', '© ' . date('Y') . ' ارتسام · بيت الفن الأصيل') ?></span>
    <span class="ow-footer-legal"><?= $owFt('ERTSSAM is a service of Elitport Company Ltd. · Unified National Number ' . $owUnn . ' · Saudi Arabia', 'ارتسام إحدى خدمات شركة إيليتبورت المحدودة · الرقم الوطني الموحد ' . $owUnn . ' · المملكة العربية السعودية') ?></span></div>
  <?php /* E-commerce authentication badge and certificate number (Saudi Business Center / maroof): ready, HIDDEN until the owner has them.
           To show it: put the badge image path and the certificate number below; it appears only when both are filled in. */
  $owEcomBadge = ''; $owEcomNo = ''; ?>
  <div class="ow-footer-ecom"<?= ($owEcomBadge === '' || $owEcomNo === '') ? ' hidden' : '' ?>><?php if ($owEcomBadge !== '' && $owEcomNo !== ''): ?><img src="<?= htmlspecialchars($owEcomBadge, ENT_QUOTES, 'UTF-8') ?>" alt="E-commerce authentication · توثيق التجارة الإلكترونية" width="56" height="56" loading="lazy"><span><?= $owFt('E-commerce authentication certificate no. ' . $owEcomNo, 'شهادة توثيق التجارة الإلكترونية رقم ' . $owEcomNo) ?></span><?php endif; ?></div>
</footer>
