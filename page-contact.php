<?php
get_header();

$contact_status = isset($_GET['contact-status'])
    ? sanitize_key(wp_unslash($_GET['contact-status']))
    : '';
$contact_details = zigurat_get_contact_details();
$contact_phones = zigurat_get_contact_phones($contact_details);
$location_url = zigurat_get_contact_location_url($contact_details);
?>

<main class="contact-page">
    <?php while (have_posts()) : ?>
        <?php the_post(); ?>
        <section class="contact-hero">
            <div class="container">
                <span class="contact-eyebrow">زیگورات</span>
                <h1><?php the_title(); ?></h1>
                <div class="contact-intro">
                    <?php
                    if (get_the_content()) {
                        the_content();
                    } else {
                        echo '<p>برای مشاوره، دریافت قیمت و شروع پروژه با ما در ارتباط باشید.</p>';
                    }
                    ?>
                </div>
            </div>
        </section>

        <section class="contact-details">
            <div class="container contact-layout">
                <aside class="contact-information">
                    <h2>راه‌های ارتباطی</h2>
                    <?php foreach ($contact_phones as $phone_index => $phone): ?>
                        <a class="contact-detail" href="tel:<?php echo esc_attr(zigurat_contact_phone_url($phone)); ?>">
                            <span><?php echo count($contact_phones) > 1 ? esc_html('تلفن ' . ($phone_index + 1)) : 'تلفن'; ?></span>
                            <strong><?php echo esc_html($phone); ?></strong>
                        </a>
                    <?php endforeach; ?>
                    <?php if (!empty($contact_details['email'])): ?>
                        <a class="contact-detail" href="mailto:<?php echo esc_attr($contact_details['email']); ?>">
                            <span>ایمیل</span>
                            <strong><?php echo esc_html($contact_details['email']); ?></strong>
                        </a>
                    <?php endif; ?>
                    <?php if (!empty($contact_details['address'])): ?>
                        <a class="contact-detail contact-detail--location" href="<?php echo esc_url($location_url); ?>" target="_blank" rel="noopener noreferrer">
                            <span>نشانی پستی</span>
                            <strong><?php echo esc_html($contact_details['address']); ?></strong>
                            <small>مشاهده لوکیشن روی نقشه</small>
                        </a>
                    <?php elseif ($location_url): ?>
                        <a class="contact-detail contact-detail--location" href="<?php echo esc_url($location_url); ?>" target="_blank" rel="noopener noreferrer">
                            <span>لوکیشن</span>
                            <strong>مشاهده موقعیت روی نقشه</strong>
                        </a>
                    <?php endif; ?>
                    <?php if (zigurat_get_social_links()): ?>
                        <div class="contact-socials">
                            <h3>شبکه‌های اجتماعی</h3>
                            <?php zigurat_render_social_links('social-links--contact'); ?>
                        </div>
                    <?php endif; ?>
                </aside>

                <div class="contact-form-card" id="consultation-form">
                    <h2>درخواست مشاوره</h2>
                    <?php if ($contact_status === 'sent') : ?>
                        <p class="contact-notice success">درخواست مشاوره شما با موفقیت ثبت شد. به‌زودی با شما تماس می‌گیریم.</p>
                    <?php elseif ($contact_status === 'invalid') : ?>
                        <p class="contact-notice error">لطفاً نام، شماره تماس و زمینه مشاوره را کامل وارد کنید.</p>
                    <?php elseif ($contact_status === 'limited') : ?>
                        <p class="contact-notice error">تعداد درخواست‌های شما بیش از حد مجاز است. لطفاً یک ساعت دیگر دوباره تلاش کنید.</p>
                    <?php elseif ($contact_status === 'error') : ?>
                        <p class="contact-notice error">ارسال پیام انجام نشد. لطفاً دوباره تلاش کنید یا تماس بگیرید.</p>
                    <?php endif; ?>
                    <form method="post" class="contact-form">
                        <?php wp_nonce_field('zigurat_send_contact_message', 'zigurat_contact_nonce'); ?>
                        <input type="hidden" name="zigurat_contact_form" value="1">
                        <div class="contact-honeypot" aria-hidden="true">
                            <label for="website">وب‌سایت</label>
                            <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
                        </div>
                        <label for="contact-name">نام و نام خانوادگی *</label>
                        <input id="contact-name" name="name" type="text" required>
                        <label for="contact-phone">شماره تماس *</label>
                        <input id="contact-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" pattern="<?php echo esc_attr(zigurat_consultation_phone_pattern()); ?>" title="شماره تماس را با ۷ تا ۱۵ رقم وارد کنید." required<?php if ($contact_status === 'invalid-phone') echo ' autofocus aria-invalid="true" aria-describedby="contact-phone-error"'; ?>>
                        <?php if ($contact_status === 'invalid-phone') : ?>
                            <p id="contact-phone-error" class="contact-notice error" role="alert">شماره تماس را با ۷ تا ۱۵ رقم وارد کنید؛ برای نمونه ۰۹۱۲۳۴۵۶۷۸۹.</p>
                        <?php endif; ?>
                        <label for="consultation-field">زمینه مشاوره *</label>
                        <select id="consultation-field" name="consultation_field" required>
                            <option value="">انتخاب کنید</option>
                            <?php foreach (zigurat_consultation_fields() as $field_key => $field_label): ?>
                                <option value="<?php echo esc_attr($field_key); ?>"><?php echo esc_html($field_label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label for="contact-email">ایمیل</label>
                        <input id="contact-email" name="email" type="email">
                        <label for="contact-message">توضیحات تکمیلی</label>
                        <textarea id="contact-message" name="message" rows="5" placeholder="اگر توضیح بیشتری دارید اینجا بنویسید."></textarea>
                        <button type="submit">ثبت درخواست مشاوره</button>
                    </form>
                </div>
            </div>
        </section>
    <?php endwhile; ?>
</main>

<?php get_footer(); ?>
