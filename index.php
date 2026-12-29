<?php
// Enable output buffering with gzip compression for faster delivery
ob_start('ob_gzhandler');

// Set cache headers for static content (5 minutes)
header('Cache-Control: public, max-age=300');
header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 300) . ' GMT');
?>
<!doctype html>
<html lang="en-IN">

<head>
    <?php include('csslink.php'); ?>
    <!-- Organization & Sitelinks Searchbox Structured Data -->
    <script type="application/ld+json">
    <?php echo json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'EducationalOrganization',
                'name' => $SITE_NAME ?? 'Lok Kala Vikas Manch (LKVM)',
                'url' => $SITE_URL,
                'logo' => $SITE_URL . '/images/logo.png',
                'description' => $settings['meta_description'] ?? 'Lok Kala Vikas Manch (LKVM) provides computer education, digital literacy, and vocational training across Bihar.',
                'telephone' => $CONTACT_MOBILE ?? '+91 9523012888',
                'email' => $CONTACT_EMAIL ?? 'info@lkvmbihar.in',
                'address' => [
                    '@type' => 'PostalAddress',
                    'streetAddress' => $ADDRESS ?? 'Lok Kala Bhawan, Gewalganj, Imamganj',
                    'addressLocality' => 'Gaya',
                    'addressRegion' => 'Bihar',
                    'postalCode' => '824206',
                    'addressCountry' => 'IN',
                ],
            ],
            [
                '@type' => 'WebSite',
                'name' => $SITE_NAME ?? 'Lok Kala Vikas Manch (LKVM)',
                'url' => $SITE_URL,
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => $SITE_URL . '/blog?q={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>
    </script>
    <script data-cfasync="false" src="https://afders.org/1/d54e8234aee8f7122cbd91b05b41b557"></script>
</head>

<body
    class="home page-template-default page page-id-54 wp-embed-responsive theme-eikra woocommerce-no-js Eikra-version-4.4.6 header-style-9 footer-style-2 has-topbar topbar-style-7 no-sidebar rt-course-grid-view product-grid-view wpb-js-composer js-comp-ver-6.9.0 vc_responsive">
    <?php // include('loader.php'); ?>
    <div id="page" class="site">
        <?php include('header.php'); ?>
        <div id="content" class="site-content">
            <div id="primary" class="content-area">
                <?php include('slider.php'); ?>
                <?php include('section.php'); ?>
                <div class="container">
                    <div class="row">
                        <div class="col-sm-12 col-12">
                            <main id="main" class="site-main">
                                <article id="post-54" class="post-54 page type-page status-publish hentry">
                                    <div class="entry-content">
                                        <?php include('section1.php'); ?>
                                        <?php // include('section2.php'); ?>
                                        <?php include('section_projects.php'); ?>
                                        <?php include('section3.php'); ?>
                                        <?php include('section4.php'); ?>
                                        <?php include('section_jobs.php'); ?>
                                        <?php include('section5.php'); ?>

                                        <?php include('section7.php'); ?>
                                         <?php include('section_recent_students.php'); ?>
                                        <?php // include('section8.php'); ?>
                                        <?php include('section6.php'); ?>
                                        <?php include('section9.php'); ?>
                                    </div>
                                </article>
                            </main>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- #content -->
        <?php include('footer.php'); ?>
</body>

</html>
<?php
// Flush output buffer
ob_end_flush();
?>