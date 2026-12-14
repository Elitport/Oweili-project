<?php
/* =====================================================================
 *  terms.php — Terms of Use («شروط الاستخدام»). Reviewed 11 Nov 2026 (no lawyer yet).
 *  Covers: ERTSSAM as the middle party, accounts, handmade art only,
 *  proof of process, artwork rights, the commission (Admin → Settings), conduct,
 *  removal, liability, Saudi law. Layout: legal_lib.php. Tables: none
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/page_cache.php'; erPublicPage();   // public page: Back opens at once, early load on touch (page_cache.php)
require_once __DIR__ . '/legal_lib.php';
require_once __DIR__ . '/platform_lib.php';   // erCommissionText: the commission from Admin → Settings
$C = ER_LEGAL_CONTACT;
/* "Buying an artwork": the checkout line shows only once payments are switched on; until then the team confirms the total in writing (owner, 15 Dec 2026) */
require_once __DIR__ . '/order_lib.php'; $buyOnline = erArtworkBuyOn();
$CO = ER_COMPANY_NAME; $CR = function_exists('erCompanyCr') ? erCompanyCr() : '';
require_once __DIR__ . '/cert_lib.php';   // ER_CERT_RIGHTS: the rights line of the certificate

erLegalPage([
    'path' => 'terms.php',
    'title_en' => 'Terms of Use', 'title_ar' => 'شروط الاستخدام', 'centered_head' => true, 'photo' => 'pen-paper',
    'lead_en' => 'The simple rules that keep ERTSSAM a trusted home for real, handmade art.',
    'lead_ar' => 'القواعد البسيطة التي تجعل ارتسام بيتا موثوقا للفن الأصيل المصنوع باليد.',
    'desc_en' => 'The rules for artists, collectors and visitors on ERTSSAM, the gallery of handmade art.',
    'desc_ar' => 'القواعد للفنانين والمقتنين والزوار في ارتسام، معرض الفن الأصيل المصنوع باليد.',
    'updated_en' => '14 November 2026', 'updated_ar' => '14 نوفمبر 2026',
    'other' => ['privacy.php', 'Privacy Policy', 'سياسة الخصوصية'],
], [
    ['agree', 'Using ERTSSAM', 'استخدام ارتسام', [
        "ERTSSAM (" . ER_SITE_HOST . ") is run by $CO, Saudi Arabia, Unified National Number " . ER_COMPANY_UNN . ($CR !== '' ? ", commercial registration $CR" : '') . ". You can reach us at $C. By using the site or opening an account, you agree to these terms and to our Privacy Policy.",
        'If you do not agree, please do not use the site.',
    ], [
        "يُدار ارتسام (" . ER_SITE_HOST . ") من قِبل " . str_replace(' ', "\u{00A0}", ER_COMPANY_NAME_AR) . " في المملكة العربية السعودية، الرقم الوطني الموحد " . ER_COMPANY_UNN . ($CR !== '' ? "، سجل تجاري رقم $CR" : '') . ". ويمكنك التواصل معنا على $C. باستخدامك الموقع أو فتح حساب، فإنك توافق على هذه الشروط وعلى سياسة الخصوصية.",
        'إن لم توافق، يرجى عدم استخدام الموقع.',
    ]],
    ['middle', 'ERTSSAM is the middle party', 'ارتسام هو الوسيط', [
        'ERTSSAM connects artists and collectors. When you press "I’m Interested", your request comes to the ERTSSAM team, and we handle the contact between you and the artist.',
        'Artists and collectors agree not to use ERTSSAM to take a sale outside ERTSSAM, and not to ask each other for private contact details through the site.',
        'Pressing "I’m Interested" is not a purchase and does not oblige you to buy. Online payments are not open yet. Until they open, our team agrees each sale with both sides.',
    ], [
        'يربط ارتسام بين الفنانين والمقتنين. حين تضغط «أنا مهتم» يصل طلبك إلى فريق ارتسام، ونتولى التواصل بينك وبين الفنان.',
        'يتعهد الفنانون والمقتنون بعدم استخدام ارتسام لإتمام البيع خارجه، وعدم طلب بيانات التواصل الخاصة من بعضهم عبر الموقع.',
        'الضغط على «أنا مهتم» ليس شراء ولا يُلزمك بالشراء. المدفوعات الإلكترونية لم تُفتح بعد، وحتى تُفتح يتفق فريقنا على كل عملية بيع مع الطرفين.',
    ]],
    ['accounts', 'Your account', 'حسابك', [
        '- You must be 18 or over, or use ERTSSAM with a parent or guardian who agrees for you.',
        '- Give true details and keep them up to date.',
        '- Keep your password private. You are responsible for what happens in your account.',
        '- One person, one account. Artists sign up as themselves, never for someone else.',
    ], [
        '- يجب أن يكون عمرك 18 عاما فأكثر، أو أن تستخدم ارتسام مع ولي أمر يوافق عنك.',
        '- قدّم بيانات صحيحة وحدّثها.',
        '- احفظ كلمة مرورك سرا. وأنت مسؤول عما يحدث في حسابك.',
        '- شخص واحد، حساب واحد. ويسجّل الفنان باسمه هو، لا عن غيره.',
    ]],
    ['handmade', 'Handmade art only', 'فن مصنوع باليد فقط', [
        'ERTSSAM is the home of real art. Every artwork must be made by the artist’s own hands.',
        '- Work made by machines that create images on their own is not allowed, in any part of the artwork.',
        '- The 25%, 50% and 100% photos must be real photos of your real artwork, taken through the ERTSSAM website camera, at the time they say.',
        '- Do not upload work by another person, copies, prints sold as originals, or photos found online.',
        'Every artwork is reviewed by our team before it appears in the Gallery. We may ask questions or more photos, and we may decline a work and tell you why.',
    ], [
        'ارتسام بيت الفن الأصيل. ويجب أن يكون كل عمل من صنع يد الفنان نفسه.',
        '- لا يُسمح بالأعمال التي تصنعها الآلات التي تولّد الصور بنفسها، في أي جزء من العمل.',
        '- يجب أن تكون صور 25% و50% و100% صورا حقيقية لعملك الحقيقي، ملتقطة عبر كاميرا موقع ارتسام، وفي الوقت الذي تشير إليه.',
        '- لا ترفع أعمال غيرك، أو نسخا، أو مطبوعات تُباع كأصلية، أو صورا من الإنترنت.',
        'يراجع فريقنا كل عمل قبل ظهوره في المعرض. وقد نطرح أسئلة أو نطلب صورا إضافية، وقد نعتذر عن عمل ونخبرك بالسبب.',
    ]],
    ['rights', 'Your artwork stays yours', 'عملك يبقى ملكك', [
        'You keep every right in your artwork. You give ERTSSAM permission to show its photos, title and story on the site and in ERTSSAM’s own posts and ads, only to present your work, for as long as it is on ERTSSAM.',
        'When you delete an artwork, we stop showing it. Posts already shared may stay where they are.',
        'Visitors may not copy, download or reuse artwork photos without the artist’s permission.',
        'When an artwork is sold: ' . lcfirst(ER_CERT_RIGHTS[0]),
        'Approved art institutes may also send articles (Art Events and Art Education). The institute must own the rights to every photo and all the text it sends. Each article is published only after the ERTSSAM team approves it.',
    ], [
        'تبقى لك كل الحقوق في عملك. وتمنح ارتسام الإذن بعرض صوره وعنوانه وقصته على الموقع وفي منشورات ارتسام وإعلاناته، لتقديم عملك فقط، ما دام على ارتسام.',
        'حين تحذف عملا نتوقف عن عرضه. وقد تبقى المنشورات التي سبق نشرها في أماكنها.',
        'لا يحق للزوار نسخ صور الأعمال أو تنزيلها أو إعادة استخدامها دون إذن الفنان.',
        'عند بيع العمل: ' . ER_CERT_RIGHTS[1],
        'يمكن للمعاهد الفنية المعتمدة أيضا إرسال مقالات (الملتقيات الفنية والتثقيف الفني). ويجب أن يملك المعهد حقوق كل صورة وكل نص يرسله. ولا يُنشر أي مقال إلا بعد موافقة فريق ارتسام.',
    ]],
    ['price', 'Prices and commission', 'الأسعار والعمولة', [
        'Artists set their own prices in Saudi riyals (SAR).',
        'When an artwork sells, ERTSSAM keeps ' . erCommissionText() . ' of the price, before VAT. This covers shipping and advertising. Joining and showing your work is free.',
        'Packaging is the artist\'s responsibility and must protect the work during shipping',
        'Once online payments open, you are paid your share after the collector confirms receipt with a photo of the artwork (or 7 days after delivery with no complaint) and ERTSSAM approves the payment. If the collector reports a problem, the payment is held until it is solved. You are responsible for any tax that applies to your own income.',
    ], [
        'يحدد الفنان أسعار أعماله بالريال السعودي.',
        'حين يُباع عمل، يحتفظ ارتسام بـ' . erCommissionText() . ' من السعر قبل ضريبة القيمة المضافة، وتغطي الشحن والإعلان. والانضمام وعرض أعمالك مجاني.',
        'التغليف على الفنان، ويجب أن يحمي العمل أثناء الشحن',
        'حين تُفتح المدفوعات الإلكترونية، تحصل على حصتك بعد أن يؤكد المقتني الاستلام مع صورة للعمل (أو بعد 7 أيام من التسليم دون شكوى) ويعتمد ارتسام الدفعة. وإن أبلغ المقتني عن مشكلة، تبقى الدفعة موقوفة حتى تُحل. وأنت مسؤول عن أي ضريبة تنطبق على دخلك.',
    ]],
    ['buying', 'Buying an artwork', 'شراء عمل فني', [
        $buyOnline ? '- Prices are shown in Saudi riyals (SAR). The full total, including VAT and delivery, is shown on the checkout page before you pay, and you receive a receipt by email after paying.'
                   : '- Prices are shown in Saudi riyals (SAR). Before you pay, our team confirms the full total with you in writing: the price, any VAT, any delivery cost, and the expected delivery date.',
        '- You receive an invoice for every sale.',
        '- When the artwork arrives, please press "I received the artwork" in your dashboard, add 1 to 3 photos of the artwork as you received it, and tick that it arrived in good condition. Photograph the artwork only, with no people and no personal details. The photos stay private (only the ERTSSAM team and the artist see them) unless you agree that ERTSSAM may share them. If you send nothing and report no problem within 7 days of delivery, the order is treated as received.',
        '- Your right to cancel: under the Saudi E-Commerce Law, you may cancel within 7 days of receiving the artwork, if it is unused and in the condition you received it. You pay the return shipping, unless the artwork arrived damaged or different from its description.',
        '- This right to cancel does not apply to a private commission made to your own description.',
        '- If the artwork arrives damaged or different from its description, tell us within 7 days of delivery, with photos. We arrange its return and give you a full refund.',
        '- If a ready artwork is delivered more than 15 days later than the date we agreed, you may cancel and get your money back, unless the delay is caused by something outside our control. This does not apply to private commissions, which will have their own terms.',
        "- Questions or complaints about a purchase: write to us first at $C. You can also contact the Ministry of Commerce.",
    ], [
        $buyOnline ? '- تُعرض الأسعار بالريال السعودي. ويُعرض المبلغ الكامل، شاملا ضريبة القيمة المضافة والتوصيل، في صفحة إتمام الشراء قبل أن تدفع، ويصلك إيصال بالبريد الإلكتروني بعد الدفع.'
                   : '- تُعرض الأسعار بالريال السعودي. وقبل أن تدفع، يؤكد لك فريقنا كتابيا المبلغ الكامل: السعر وأي ضريبة قيمة مضافة وأي تكلفة توصيل وموعد التوصيل المتوقع.',
        '- تحصل على فاتورة لكل عملية بيع.',
        '- حين يصلك العمل، يرجى الضغط على «استلمت العمل» في لوحتك، وإضافة من صورة إلى 3 صور للعمل كما استلمته، والتأشير على أنه وصل بحالة سليمة. صوّر العمل فقط، بدون أشخاص أو تفاصيل شخصية. وتبقى الصور خاصة (لا يراها إلا فريق ارتسام والفنان) ما لم توافق على أن تنشرها ارتسام. وإن لم ترسل شيئا ولم تبلغ عن مشكلة خلال 7 أيام من التسليم، يُعدّ الطلب مستلَما.',
        '- حقك في الإلغاء: وفق نظام التجارة الإلكترونية السعودي، يمكنك الإلغاء خلال 7 أيام من استلام العمل، إن لم يُستخدم وبقي بالحالة التي استلمته بها. وتتحمل تكلفة شحن الإرجاع، إلا إن وصل العمل تالفا أو مختلفا عن وصفه.',
        '- لا ينطبق حق الإلغاء على العمل الخاص المصنوع وفق وصفك أنت.',
        '- إن وصل العمل تالفا أو مختلفا عن وصفه، أخبرنا خلال 7 أيام من التسليم مع صور. ونرتب إرجاعه ونرد لك المبلغ كاملا.',
        '- إن تأخر توصيل عمل جاهز أكثر من 15 يوما عن الموعد المتفق عليه، يمكنك الإلغاء واسترداد مالك، إلا إن كان التأخير لسبب خارج عن إرادتنا. ولا ينطبق ذلك على الأعمال الخاصة، فلها شروطها الخاصة.',
        "- للأسئلة أو الشكاوى عن عملية شراء: راسلنا أولا على $C. ويمكنك أيضا التواصل مع وزارة التجارة.",
    ]],
    /* Courses and museum tickets: cancellation and refunds, each rule with its official source. Only the rules of what is switched on (booking_lib.php, 14 / 15 Nov 2026) */
    ...((function () { require_once __DIR__ . '/booking_lib.php'; if (!erBookingsReady()) return []; $c = erCoursesOn(); $t = erBookingsOn();
        if (!$c && !$t) return [];
        return [['bookings', $c && $t ? 'Courses and museum tickets: cancelling and refunds' : ($c ? 'Courses: cancelling and refunds' : 'Museum tickets: cancelling and refunds'),
                 $c && $t ? 'الدورات وتذاكر المتاحف: الإلغاء والاسترداد' : ($c ? 'الدورات: الإلغاء والاسترداد' : 'تذاكر المتاحف: الإلغاء والاسترداد'), [], [], erBookingTermsHtml()]]; })()),
    ['site', 'ERTSSAM’s own content', 'محتوى ارتسام', [
        'The ERTSSAM name, logo, design and our own texts belong to ERTSSAM. Please do not copy them without our permission.',
        'Links to other websites are there to help you. We are not responsible for their content.',
    ], [
        'اسم ارتسام وشعاره وتصميمه ونصوصنا ملك لارتسام. يرجى عدم نسخها دون إذننا.',
        'الروابط إلى مواقع أخرى موجودة لمساعدتك، ولسنا مسؤولين عن محتواها.',
    ]],
    ['conduct', 'Be kind and fair', 'كن لطيفا وعادلا', [
        '- Respect other people and Saudi law and values.',
        '- No false, hurtful or offensive content.',
        '- No attempts to break, overload or get around the site’s safety measures.',
        '- No automatic copying of the site or its content.',
    ], [
        '- احترم الآخرين وأنظمة المملكة وقيمها.',
        '- لا محتوى كاذبا أو جارحا أو مسيئا.',
        '- لا محاولات لتعطيل الموقع أو إثقاله أو تجاوز وسائل حمايته.',
        '- لا نسخ آلي للموقع أو محتواه.',
    ]],
    ['removal', 'When we may step in', 'متى قد نتدخل', [
        'We may hide an artwork, or suspend or close an account, when these terms are broken or when the law asks us to. When we can, we tell you why first and give you a chance to fix it.',
        'You can close your account at any time. See "How to delete your data" in the Privacy Policy.',
    ], [
        'قد نخفي عملا أو نوقف حسابا أو نغلقه عند مخالفة هذه الشروط أو حين يطلب النظام ذلك. ومتى أمكن نخبرك بالسبب أولا ونمنحك فرصة للتصحيح.',
        'يمكنك إغلاق حسابك في أي وقت. راجع «كيف تحذف بياناتك» في سياسة الخصوصية.',
    ]],
    ['liability', 'Our responsibility', 'مسؤوليتنا', [
        'We work hard to keep ERTSSAM safe, true and working. Still, the site is offered as it is, and it may sometimes be unavailable.',
        'Artists are responsible for their artworks and what they say about them. As far as Saudi law allows, ERTSSAM is not responsible for indirect losses from using the site.',
    ], [
        'نعمل بجد ليبقى ارتسام آمنا وصادقا ويعمل جيدا. ومع ذلك يُقدَّم الموقع كما هو، وقد يتوقف أحيانا.',
        'الفنانون مسؤولون عن أعمالهم وما يقولونه عنها. وبالقدر الذي يسمح به النظام السعودي، لا يتحمل ارتسام الخسائر غير المباشرة الناتجة عن استخدام الموقع.',
    ]],
    ['law', 'Saudi law', 'النظام السعودي', [
        'These terms follow the laws of the Kingdom of Saudi Arabia. If there is a dispute, we will first try to solve it together, kindly. If that does not work, the competent courts in Saudi Arabia decide.',
        'If the English and Arabic versions ever differ, the Arabic version applies.',
    ], [
        'تخضع هذه الشروط لأنظمة المملكة العربية السعودية. وعند أي خلاف نحاول أولا حله معا بالحسنى، فإن لم يتيسر تختص به المحاكم المختصة في المملكة.',
        'وإن اختلفت النسختان العربية والإنجليزية يوما، تُعتمد النسخة العربية.',
    ]],
    ['contact', 'Changes and contact', 'التغييرات والتواصل', [
        "We may update these terms. When a change is important, we tell you first. Questions are always welcome at $C.",
    ], [
        "قد نحدّث هذه الشروط، وإن كان التغيير مهما نخبرك أولا. ونرحب بأسئلتك دائما على $C.",
    ]],
]);
