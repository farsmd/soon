<?php
// products.php — کاتالوگ عمومی محصولات (فاز ۲ / نسخه ۶)
// فهرست محصولات و صفحه هر محصول با قالب‌های دیتابیسی «catalog» و «product» ساخته می‌شود.
// قیمت‌ها متری هستند؛ برآوردگر صفحه محصول با همان موتور قیمت config.php کار می‌کند.
// ثبت سفارش در فاز ۳ اضافه می‌شود؛ فعلاً CTA به فرم تماس صفحه اصلی است.

declare(strict_types=1);

require __DIR__ . '/core/config.php';

// نشست عمومی (برای CSRF فرم ثبت سفارش) — باید قبل از هر خروجی شروع شود
// نشست‌ها داخل دیتابیس سیستم ذخیره می‌شوند (نسخه ۸٫۲٫۱) تا پاک‌سازی و قفلِ مسیر
// نشستِ هاست اشتراکی نتواند نشست را بکشد و فرم‌ها را با خطای CSRF بکشد.
cms_session_start();

// لاگ بازدید و کلیک‌های سایت (نسخه ۸٫۲) — برای بیکن کلیک همین‌جا پاسخ داده و تمام می‌شود
track_public_request();

// پردازش ثبت سفارش از صفحه محصول قبل از هر خروجی
process_site_order();

$settings = all_settings();
$siteTitle = (string) ($settings['site_title'] ?? 'وب‌سایت من');
$catalogTitle = (string) ($settings['catalog_title'] ?? 'کاتالوگ محصولات');
$catalogPublic = ($settings['catalog_public'] ?? '1') === '1';

// ---------- کاتالوگ غیرفعال است ----------
if (!$catalogPublic) {
    http_response_code(404);
    $title = 'صفحه پیدا نشد — ' . $siteTitle;
    $desc = (string) ($settings['site_description'] ?? '');
    $body = '<section class="content-section"><div class="container">'
        . '<h1>این بخش در دسترس نیست</h1>'
        . '<p>کاتالوگ محصولات در حال حاضر نمایش عمومی ندارد. برای دریافت اطلاعات محصولات با ما در تماس باشید.</p>'
        . '<p><a class="btn" href="' . e(pretty_url('index.php')) . '">بازگشت به صفحه اصلی</a></p>'
        . '</div></section>';
    echo skeleton_head($settings, $title, $desc);
    echo render_db_template('header', $settings) . "\n";
    echo '<main id="main">' . "\n" . $body . "\n" . '</main>' . "\n";
    echo render_db_template('footer', $settings) . "\n";
    echo skeleton_foot();
    exit;
}

$productId = (int) ($_GET['id'] ?? 0);

// ---------- صفحه یک محصول ----------
if ($productId > 0) {
    $product = get_product($productId);
    if ($product === null || (int) ($product['is_active'] ?? 0) !== 1) {
        http_response_code(404);
        $title = 'محصول پیدا نشد — ' . $siteTitle;
        $body = '<section class="content-section"><div class="container">'
            . '<h1>محصول پیدا نشد</h1>'
            . '<p>این محصول وجود ندارد یا غیرفعال است.</p>'
            . '<p><a class="btn" href="' . e(pretty_url('products.php')) . '">بازگشت به کاتالوگ</a></p>'
            . '</div></section>';
        echo skeleton_head($settings, $title, (string) ($settings['site_description'] ?? ''));
        echo render_db_template('header', $settings) . "\n";
        echo '<main id="main">' . "\n" . $body . "\n" . '</main>' . "\n";
        echo render_db_template('footer', $settings) . "\n";
        echo skeleton_foot();
        exit;
    }

    $retailBase  = product_base_price_per_meter($product, false);
    $partnerBase = product_base_price_per_meter($product, true);
    $isPerWatt = ((string) ($product['pricing_model'] ?? 'per_meter')) === 'per_watt';
    $basePriceFmt = $isPerWatt && (int) ($product['base_price'] ?? 0) > 0 ? format_price((int) $product['base_price']) : '';
    $ppwFmt = $isPerWatt && (int) ($product['price_per_watt'] ?? 0) > 0 ? format_price((int) $product['price_per_watt']) : '';
    // قاب‌ها برای نمایش (قیمت صفر = طبق سفارش)
    $frameLine = '';
    if ($isPerWatt && !empty($product['frame_options_json'])) {
        $fr = json_decode((string) $product['frame_options_json'], true);
        if (is_array($fr) && $fr !== []) {
            $parts = [];
            foreach ($fr as $f) {
                $fn = trim((string) ($f['name'] ?? ''));
                if ($fn === '') { continue; }
                $fp = (int) ($f['price'] ?? 0);
                $parts[] = $fn . ': ' . ($fp > 0 ? format_price($fp) . ' تومان' : 'طبق سفارش');
            }
            if ($parts !== []) { $frameLine = implode(' | ', $parts); }
        }
    }
    $extra = [
        'catalog_title' => $catalogTitle,
        'product_name'  => (string) $product['name'],
        'product_image' => uploaded_image_url($product['image'] ?? ''),
        'product_description' => (string) ($product['description'] ?? ''),
        'category_title'      => (string) ($product['category_title'] ?? ''),
        'price_per_meter_formatted'         => format_price($retailBase),
        'partner_price_per_meter_formatted' => $partnerBase != $retailBase ? format_price($partnerBase) : '',
        'partner_discount_percent' => ($retailBase > 0 && $partnerBase < $retailBase) ? (string) round((($retailBase - $partnerBase) / $retailBase) * 100) : '',
        'is_per_watt'            => $isPerWatt ? '1' : '',
        'base_price_formatted'   => $basePriceFmt,
        'price_per_watt_formatted' => $ppwFmt,
        'frame_options_line'     => $frameLine,
        'product_specs'      => product_specs_html($product),
        'product_gallery'    => product_gallery_html((int) $product['id']),
        'product_id'         => (int) $product['id'],
        'attributes_options' => product_options_selects_html($product),
        'estimator'          => product_estimator_html($product),
    ];
    // سئوی محصول (نسخه ۸٫۱۰٫۰): از فیلدهای سئو استفاده می‌شود، در غیر این صورت از نام و توضیح
    $seoTitle = trim((string) ($product['seo_title'] ?? ''));
    $title = $seoTitle !== '' ? $seoTitle : (string) $product['name'] . ' — ' . $siteTitle;
    $seoDesc = trim((string) ($product['seo_description'] ?? ''));
    if ($seoDesc !== '') {
        $desc = $seoDesc;
    } elseif (trim((string) ($product['description'] ?? '')) !== '') {
        $desc = mb_substr(trim(strip_tags((string) $product['description'])), 0, 160);
    } else {
        $desc = (string) ($settings['site_description'] ?? '');
    }
    $seoKeywords = trim((string) ($product['seo_keywords'] ?? ''));
    // JSON-LD محصول
    $canonBase = site_base_url($settings);
    $prodImage = (string) ($product['image'] ?? '');
    $prodImageUrl = $prodImage !== '' ? $canonBase . '/' . uploaded_image_url($prodImage) : '';
    $productJsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => (string) $product['name'],
        'description' => $desc,
        'sku' => (string) ($product['sku'] ?? ''),
        'brand' => ['@type' => 'Brand', 'name' => $siteTitle],
    ];
    if ($prodImageUrl !== '') {
        $productJsonLd['image'] = $prodImageUrl;
    }
    $retailPrice = product_base_price_per_meter($product, false);
    if ($retailPrice > 0) {
        $productJsonLd['offers'] = [
            '@type' => 'Offer',
            'priceCurrency' => 'IRR',
            // قیمت‌ها در سیستم تومان ذخیره می‌شوند؛ اسکیما با ارز IRR باید به ریال باشد (×۱۰)
            'price' => (string) (int) round($retailPrice * 10),
            'availability' => 'https://schema.org/InStock',
        ];
    }
    $canonBase = site_base_url($settings);
    $seoData = [
        'type' => 'product',
        'keywords' => $seoKeywords,
        'image' => $prodImage !== '' ? uploaded_image_url($prodImage) : '',
        'jsonld' => $productJsonLd,
        'url' => $canonBase !== '' ? $canonBase . '/products?id=' . $productId : '',
        'breadcrumbs' => [
            ['name' => 'خانه', 'url' => $canonBase . '/'],
            ['name' => (string) ($settings['catalog_title'] ?? 'محصولات'), 'url' => $canonBase . '/products'],
            ['name' => (string) ($product['name'] ?? ''), 'url' => $canonBase . '/products?id=' . $productId],
        ],
    ];

    echo skeleton_head($settings, $title, $desc, $seoData);
    echo render_db_template('header', $settings) . "\n";
    echo '<main id="main">' . "\n";
    echo render_db_template('product', $settings, null, null, $extra) . "\n";
    // فرم سفارش فقط در صفحه جداگانه /order (نسخه ۹٫۹۹٫۶۸)
    echo '</main>' . "\n";
    echo render_db_template('footer', $settings) . "\n";
    echo skeleton_foot();
    exit;
}

// ---------- فهرست کاتالوگ (با فیلتر دسته) ----------
$catId = (int) ($_GET['cat'] ?? 0);
$activeCat = null;
if ($catId > 0) {
    $activeCat = get_category($catId);
    if ($activeCat === null || (int) ($activeCat['is_active'] ?? 0) !== 1) {
        $activeCat = null;
        $catId = 0;
    }
}
$products = get_products(true, $activeCat !== null ? (int) $activeCat['id'] : null);

$extra = [
    'catalog_title'    => $catalogTitle,
    'categories_nav'   => catalog_categories_nav_html($activeCat !== null ? (int) $activeCat['id'] : null),
    'products_grid'    => catalog_products_grid_html($products),
    'category_title'   => $activeCat !== null ? (string) $activeCat['title'] : '',
];

$title = $catalogTitle . ($activeCat !== null ? ' — ' . (string) $activeCat['title'] : '') . ' — ' . $siteTitle;
$desc = (string) ($settings['site_description'] ?? '');
$canonBase = site_base_url($settings);
$catalogSeo = [
    'url' => $canonBase !== '' ? $canonBase . '/products' . ($catId > 0 ? '?cat=' . $catId : '') : '',
    'breadcrumbs' => [
        ['name' => 'خانه', 'url' => $canonBase . '/'],
        ['name' => $catalogTitle, 'url' => $canonBase . '/products'],
    ],
];

echo skeleton_head($settings, $title, $desc, $catalogSeo);
echo render_db_template('header', $settings) . "\n";
echo '<main id="main">' . "\n";
// قالب catalog باید پلیس‌هولدر گرید محصولات را داشته باشد و خروجی نهایی نباید
// placeholder خام داشته باشد؛ در غیر این صورت از قالب داخلی سالم استفاده می‌شود
// تا بازدیدکننده هیچ‌وقت قالب خام نبیند (۱۰٫۲۲)
$catalogTpl = get_template_content('catalog');
$catalogCtx = template_context('catalog', $settings, null, null, $extra);
$useCatalogFallback = (strpos($catalogTpl, '{{products_grid}}') === false);
$catalogHtml = $useCatalogFallback ? '' : tpl_render($catalogTpl, $catalogCtx);
if (!$useCatalogFallback && preg_match('/\\{\\{\\s*[#\\/]?[a-z_]/i', $catalogHtml)) {
    $useCatalogFallback = true; // قالب ناسازگار: placeholder خام در خروجی
}
if ($useCatalogFallback) {
    $catalogHtml = tpl_render(
        '<section class="content-section catalog-section">' . "\n" .
        '    <div class="container">' . "\n" .
        '        <h1>{{catalog_title}}</h1>' . "\n" .
        '        {{categories_nav}}' . "\n" .
        '        {{products_grid}}' . "\n" .
        '    </div>' . "\n" .
        '</section>',
        $catalogCtx
    );
}
echo $catalogHtml . "\n";
echo '</main>' . "\n";
echo render_db_template('footer', $settings) . "\n";
echo skeleton_foot();
