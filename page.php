<?php
require_once 'connection.php';

// Get the slug from URL, default to 404 if not present
$slug = isset($_GET['slug']) ? trim($_GET['slug']) : '';

// Fetch the page content from the database using a prepared statement to prevent SQL injection
$stmt = $con->prepare("SELECT * FROM webpage WHERE slug = ? AND status = 1");
$stmt->bind_param("s", $slug);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $res = $result->fetch_assoc();
} else {
    // If no page found, include the aesthetic 404 page
    http_response_code(404);
    include '404.php';
    exit();
}
?>
<!doctype html>
<html lang="en-IN">
<head>
    <?php
    $custom_seo = true;
    include('csslink.php');
    $page_seo_title = htmlspecialchars(!empty($res['title']) ? $res['title'] : $res['name']) . ' | ' . htmlspecialchars($SITE_NAME ?? 'LKVM');
    $page_seo_desc = htmlspecialchars(mb_substr(trim(strip_tags($res['des'] ?? '')), 0, 160));
    $page_canonical = $SITE_URL . '/' . urlencode($res['slug']);
    ?>
    <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1">
    <title><?php echo $page_seo_title; ?></title>
    <meta name="description" content="<?php echo $page_seo_desc; ?>">
    <link rel="canonical" href="<?php echo htmlspecialchars($page_canonical); ?>">
    <meta property="og:locale" content="en_IN">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php echo htmlspecialchars($page_canonical); ?>">
    <meta property="og:title" content="<?php echo $page_seo_title; ?>">
    <meta property="og:description" content="<?php echo $page_seo_desc; ?>">
    <meta property="og:image" content="<?php echo !empty($settings['og_image']) ? htmlspecialchars($settings['og_image']) : $SITE_URL . '/images/logo.png'; ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo $page_seo_title; ?>">
    <meta name="twitter:description" content="<?php echo $page_seo_desc; ?>">
    <meta name="twitter:image" content="<?php echo !empty($settings['og_image']) ? htmlspecialchars($settings['og_image']) : $SITE_URL . '/images/logo.png'; ?>">

    <style id='eikra-style-inline-css' type='text/css'>
        .entry-banner {
            background: url(images/banner.jpg) no-repeat scroll center center / cover;
        }
        .content-area {
            padding-top: 50px;
            padding-bottom: 0px;
        }
        #learn-press-block-content span {
            background-image: url("images/preloader.gif");
        }
        /* Clean CMS Page Typography */
        .entry-content p {
            margin-bottom: 14px;
            line-height: 1.75;
        }
        .entry-content ul, .entry-content ol {
            margin: 8px 0 16px 0;
            padding-left: 26px;
        }
        .entry-content li {
            margin-bottom: 6px !important;
            padding-left: 4px !important;
            line-height: 1.65 !important;
            font-size: 16px !important;
            font-weight: 400 !important;
        }
    </style>
</head>
<body class="home page-template-default page wp-embed-responsive theme-eikra woocommerce-no-js Eikra-version-4.4.6 header-style-9 footer-style-2 has-topbar topbar-style-7 no-sidebar rt-course-grid-view product-grid-view wpb-js-composer js-comp-ver-6.9.0 vc_responsive">
    
    <div id="page" class="site">
        <?php include('header.php'); ?>

        <div id="content" class="site-content">
            <div class="entry-banner">
                <div class="container">
                    <div class="entry-banner-content">
                        <h1 class="entry-title"><?php echo $res ? $res['name'] : 'Page Not Found'; ?></h1>
                        <div class="breadcrumb-area">
                            <div class="entry-breadcrumb">
                                <span property="itemListElement" typeof="ListItem">
                                    <a property="item" typeof="WebPage" title="Home" href="<?php echo $SITE_URL; ?>" class="home">
                                        <span property="name">Home</span>
                                    </a>
                                    <meta property="position" content="1">
                                </span> &gt; 
                                <span property="itemListElement" typeof="ListItem">
                                    <span property="name" class="post post-page current-item"><?php echo $res ? $res['name'] : '404'; ?></span>
                                    <meta property="position" content="2">
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div id="primary" class="content-area">
                <div class="container">
                    <div class="row">
                        <div class="col-sm-12 col-12">
                            <main id="main" class="site-main">
                                <article class="page type-page status-publish hentry">
                                    <div class="entry-content">
                                        <div class="vc_row wpb_row vc_row-fluid vc_custom_1510748400939">
                                            <div class="wpb_column vc_column_container vc_col-sm-12">
                                                <div class="vc_column-inner">
                                                    <div class="wpb_wrapper">
                                                        <div class="wpb_text_column wpb_content_element">
                                                            <div class="wpb_wrapper" style="min-height: 40vh;">
                                                                <?php if ($res): ?>
                                                                    <?php if (!empty($res['des'])): ?>
                                                                        <?php echo preg_replace('/<(\/?)h1(\b[^>]*)>/i', '<$1h2$2>', $res['des']); ?>
                                                                    <?php else: ?>
                                                                        <p>Content for this page is coming soon. Please check back later for updated information.</p>
                                                                    <?php endif; ?>
                                                                <?php else: ?>
                                                                    <div class="alert alert-warning text-center">
                                                                        <h4>404 - Page Not Found</h4>
                                                                        <p>The page you are looking for does not exist or has been moved.</p>
                                                                        <a href="<?php echo $SITE_URL; ?>" class="btn btn-primary mt-3">Return to Home</a>
                                                                    </div>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="vc_row-full-width vc_clearfix"></div>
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
    </div>
</body>
</html>
