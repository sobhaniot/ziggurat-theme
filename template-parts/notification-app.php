<?php
if (!defined('ABSPATH')) {
    exit;
}
$assets = get_template_directory_uri() . '/assets';
$script = '/assets/js/manager-followup-controls.js';
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#211e19">
    <link rel="manifest" href="<?php echo esc_url($manifest_url); ?>">
    <title>اعلان‌های زیگورات</title>
    <style>
        @font-face { font-family: Tanha; src: url('<?php echo esc_url($assets . '/fonts/Tanha-FD.woff2'); ?>') format('woff2'); }
        body { margin: 0; padding: 24px; background: #f8f5ee; color: #211e19; font: 16px/1.8 Tanha, sans-serif; }
        main { max-width: 440px; margin: 24px auto; padding: 24px; border: 1px solid #d2c8b4; border-radius: 12px; background: #fff; }
        h1 { font-size: 1.4rem; margin-block: 0 12px; }
        button, .login { display: inline-block; padding: 8px 14px; border: 1px solid #c89428; border-radius: 9px; background: #c89428; color: #211a0c; font: inherit; text-decoration: none; cursor: pointer; }
        button.is-enabled { background: #e9f7ef; color: #22613d; border-color: #79b996; }
        output { display: block; margin-block-start: 10px; }
        output:empty { display: none; }
        output[data-error="true"] { color: #842626; background: #fdf2f2; padding: 8px; border: 1px solid #e8bbbb; border-radius: 8px; }
        @media (display-mode: standalone) { .install-hint { display: none; } }
    </style>
</head>
<body>
<main id="notification-app">
    <h1>اعلان‌های زیگورات</h1>
    <p>یادآوری‌های پیگیری مشتری و پروژه را روی این دستگاه دریافت کنید.</p>
    <p class="install-hint">از منوی مرورگر «افزودن به صفحهٔ اصلی» را بزنید. سپس برنامه را از صفحهٔ اصلی باز و اعلان را فعال کنید.</p>
    <?php if ($push_config): ?>
        <button type="button" data-crm-push><b>فعال‌کردن اعلان این دستگاه</b></button>
        <output role="status" aria-live="polite"></output>
    <?php elseif (!is_user_logged_in()): ?>
        <a class="login" href="<?php echo esc_url(wp_login_url($app_url)); ?>">ورود به حساب زیگورات</a>
    <?php else: ?>
        <p>برای فعال‌کردن اعلان، با حساب دارای دسترسی به پنل وارد شوید.</p>
    <?php endif; ?>
</main>
<?php if ($push_config): ?>
    <script src="<?php echo esc_url(add_query_arg('ver', filemtime(get_template_directory() . $script), get_template_directory_uri() . $script)); ?>"></script>
    <script>
        const app = document.getElementById('notification-app');
        const status = app.querySelector('output');
        window.ziguratFollowupPush(app, <?php echo wp_json_encode($push_config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>, function (message, type) {
            status.dataset.error = String(type === 'error');
            status.textContent = message;
        });
    </script>
<?php endif; ?>
</body>
</html>
