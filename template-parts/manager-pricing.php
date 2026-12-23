<?php
if (!defined('ABSPATH') || !zigurat_is_manager()) {
    return;
}
$calculator = isset($_GET['calculator']) && is_string($_GET['calculator'])
    ? sanitize_key(wp_unslash($_GET['calculator']))
    : '';
if (!in_array($calculator, array('', 'lightbox', 'composite', 'flexi', 'letters'), true)) {
    $calculator = '';
}
$pricing_url = add_query_arg('manager-section', 'pricing', zigurat_manager_login_url());
?>
<section class="manager-pricing" aria-labelledby="manager-pricing-title"<?php echo $calculator === 'composite' ? ' data-pricing-calculator-editor' : ''; ?>>
    <div class="manager-pricing__toolbar no-print">
        <a href="<?php echo esc_url($calculator ? $pricing_url : zigurat_manager_login_url()); ?>"><?php echo $calculator ? 'بازگشت به محصولات' : 'بازگشت به پنل مدیران'; ?></a>
    </div>

    <?php if ($calculator === ''): ?>
        <header class="manager-pricing__heading">
            <span>ابزارهای برآورد قیمت</span>
            <h2 id="manager-pricing-title">محاسبه قیمت</h2>
            <p>محصول موردنظر را انتخاب کنید تا نرخ‌ها، ابعاد و هزینه‌های مربوط به همان محصول محاسبه شوند.</p>
        </header>
        <div class="manager-pricing-products">
            <a href="<?php echo esc_url(add_query_arg(array('manager-section'=>'pricing','calculator'=>'lightbox'), zigurat_manager_login_url())); ?>">
                <span aria-hidden="true">▣</span>
                <strong>محاسبه قیمت لایت‌باکس</strong>
                <small>تفکیک هزینهٔ چاپ، دوخت، MDF، فریم‌لس، SMD، ترانس و نصب</small>
            </a>
            <a href="<?php echo esc_url(add_query_arg(array('manager-section'=>'pricing','calculator'=>'composite'), zigurat_manager_login_url())); ?>">
                <span aria-hidden="true">▦</span>
                <strong>محاسبه قیمت تابلو کامپوزیت</strong>
                <small>محاسبه کامپوزیت براساس ورق مصرفی و انتخاب مستقل مبنای آهن، دستمزد نصاب و لوازم مصرفی، همراه با کرایه، سود و درصد مشترک بیمه و مالیات</small>
            </a>
            <a href="<?php echo esc_url(add_query_arg(array('manager-section'=>'pricing','calculator'=>'flexi'), zigurat_manager_login_url())); ?>">
                <span aria-hidden="true">▤</span>
                <strong>محاسبه قیمت فلکسی</strong>
                <small>محاسبه رول فلکسی و پرت، سپری، مغزی، کلیپس، کاور، نصب و آهن‌کشی همراه با تودلی‌ها</small>
            </a>
            <a href="<?php echo esc_url(add_query_arg(array('manager-section'=>'pricing','calculator'=>'letters'), zigurat_manager_login_url())); ?>">
                <span aria-hidden="true">حـ</span>
                <strong>محاسبه قیمت حروف</strong>
                <small>خواندن طرح SVG، چیدمان بهینه، محاسبه پرت و برآورد هزینه ساخت همراه با سود، بیمه و مالیات</small>
            </a>
        </div>
    <?php elseif ($calculator === 'letters'): ?>
        <?php get_template_part('template-parts/manager-pricing-letters'); ?>
    <?php elseif ($calculator === 'lightbox'):
        $settings = zigurat_get_lightbox_pricing_settings();
        $last_costs = zigurat_get_lightbox_last_costs();
        $pricing_status = isset($_GET['pricing-status']) ? sanitize_key(wp_unslash($_GET['pricing-status'])) : '';
    ?>
        <header class="manager-pricing__heading">
            <span>برآورد محصول</span>
            <h2 id="manager-pricing-title">محاسبه قیمت لایت‌باکس</h2>
            <p>ابعاد، مصرف متریال و هزینهٔ هر بخش جداگانه محاسبه می‌شود.</p>
        </header>

        <div class="manager-pricing-layout">
            <aside class="manager-pricing-rates">
                <h3>نرخ متریال و قطعات</h3>
                <p>مبالغ به ریال هستند و نرخ‌ها برای محاسبه‌های بعدی ذخیره می‌شوند.</p>
                <form data-pricing-rates-form="lightbox" data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-rates-nonce="<?php echo esc_attr(wp_create_nonce('zigurat_lightbox_rates')); ?>">
                    <label>چاپ تکستایل هر مترمربع (ریال)<input name="textile_sqm_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['textile_sqm_rate']); ?>"></label>
                    <label>دوخت هر متر محیط (ریال)<input name="stitching_perimeter_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['stitching_perimeter_rate']); ?>"></label>
                    <label>قیمت MDF هر مترمربع (ریال)<input name="mdf_sqm_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['mdf_sqm_rate']); ?>"></label>
                    <label>قیمت PVC هر مترمربع (ریال)<input name="pvc_sqm_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['pvc_sqm_rate']); ?>"></label>
                    <label>قیمت هر شاخه فریم‌لس (ریال)<input name="frameless_bar_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['frameless_bar_rate']); ?>"></label>
                    <label>طول شاخه فریم‌لس (متر)<input name="frameless_bar_length" type="text" inputmode="decimal" value="<?php echo esc_attr($settings['frameless_bar_length']); ?>"></label>
                    <label>قیمت هر عدد کنجی (ریال)<input name="corner_connector_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['corner_connector_rate']); ?>"></label>
                    <label>قیمت شاخه SMD یک‌متری (ریال)<input name="smd_bar_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['smd_bar_rate']); ?>"></label>
                    <label>مصرف جریان هر شاخهٔ یک‌متری SMD (آمپر)<input name="smd_current_per_bar" type="text" inputmode="decimal" value="<?php echo esc_attr($settings['smd_current_per_bar']); ?>"><small>در ۱۲ ولت معمولاً حدود ۰٫۵ تا ۱٫۲ آمپر در متر دیده می‌شود؛ مقدار روی مشخصات همان ریسه را وارد کنید.</small></label>
                    <label>ولتاژ SMD (ولت)<select name="smd_voltage"><option value="12" <?php selected((int) $settings['smd_voltage'], 12); ?>>۱۲ ولت</option><option value="24" <?php selected((int) $settings['smd_voltage'], 24); ?>>۲۴ ولت</option></select></label>
                    <label>رزرو توان ترانس (درصد)<input name="transformer_reserve_percent" type="text" inputmode="decimal" value="<?php echo esc_attr($settings['transformer_reserve_percent']); ?>"></label>
                    <label>قیمت سیم هر متر (ریال)<input name="wire_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['wire_rate']); ?>"></label>
                    <details class="manager-lightbox-transformer-rates"><summary>قیمت انواع ترانس</summary><div>
                        <?php foreach (array(60=>'۶۰ وات',100=>'۱۰۰ وات',120=>'۱۲۰ وات',200=>'۲۰۰ وات',300=>'۳۰۰ وات',400=>'۴۰۰ وات') as $watts => $label): ?>
                            <label>ترانس <?php echo esc_html($label); ?> — قیمت (ریال)<input name="transformer_<?php echo esc_attr($watts); ?>_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['transformer_' . $watts . '_rate']); ?>"></label>
                        <?php endforeach; ?>
                    </div></details>
                    <small class="manager-pricing-rates__status <?php echo $pricing_status === 'saved' ? 'is-saved' : ($pricing_status ? 'is-error' : ''); ?>" data-pricing-rates-status role="<?php echo $pricing_status && $pricing_status !== 'saved' ? 'alert' : 'status'; ?>"><?php echo $pricing_status === 'saved' ? 'نرخ‌های پایه با موفقیت ذخیره شدند.' : ($pricing_status ? 'ذخیره نرخ‌ها انجام نشد؛ دوباره تلاش کنید.' : 'تغییر نرخ‌ها به‌صورت خودکار ذخیره می‌شود.'); ?></small>
                </form>
                <?php if (!empty($settings['updated_at'])): ?><small class="manager-pricing-rates__updated">آخرین به‌روزرسانی: <?php echo esc_html($settings['updated_at']); ?></small><?php endif; ?>
            </aside>

            <form class="manager-lightbox-calculator" data-lightbox-calculator data-rates="<?php echo esc_attr(wp_json_encode($settings)); ?>" data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-costs-nonce="<?php echo esc_attr(wp_create_nonce('zigurat_lightbox_last_costs')); ?>">
                <div class="manager-lightbox-fields">
                    <label>طول لایت‌باکس (سانتی‌متر) *<input name="length" type="text" inputmode="decimal" placeholder="مثلاً ۲۴۰" required></label>
                    <label>عرض لایت‌باکس (سانتی‌متر) *<input name="width" type="text" inputmode="decimal" placeholder="مثلاً ۱۸۰" required></label>
                    <label>روش محاسبه نصب<select name="installation_mode"><option value="fixed" <?php selected($last_costs['installation_mode'], 'fixed'); ?>>هزینه نصب کلی</option><option value="perimeter" <?php selected($last_costs['installation_mode'], 'perimeter'); ?>>براساس متر محیط</option></select></label>
                    <label><span data-lightbox-installation-label><?php echo $last_costs['installation_mode'] === 'perimeter' ? 'نرخ نصب هر متر محیط (ریال)' : 'هزینه نصب کلی (ریال)'; ?></span><input name="installation" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $last_costs['installation']); ?>"></label>
                    <label>فاصلهٔ بین شاخه‌های SMD (سانتی‌متر)<input name="smd_spacing_cm" type="text" inputmode="decimal" value="<?php echo esc_attr($last_costs['smd_spacing_cm']); ?>"><small>تعداد ردیف‌ها و شاخه‌های یک‌متری از این فاصله و ابعاد محاسبه می‌شود.</small></label>
                    <label>هزینه ایاب و ذهاب (ریال)<input name="travel" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $last_costs['travel']); ?>"></label>
                    <label>درصد سود<input name="profit_percent" type="text" inputmode="decimal" value="<?php echo esc_attr($last_costs['profit_percent']); ?>" placeholder="مثلاً ۲۵"></label>
                    <label class="manager-lightbox-back-material">جنس پشت لایت‌باکس<select name="back_material"><option value="mdf" <?php selected($last_costs['back_material'], 'mdf'); ?>>MDF</option><option value="pvc" <?php selected($last_costs['back_material'], 'pvc'); ?>>PVC</option></select></label>
                </div>
                <small class="manager-pricing-autosave">آخرین مبلغ واردشده در هزینه‌های جانبی به‌صورت خودکار ذخیره می‌شود.</small>
                <div class="manager-pricing-formula"><strong>مبنای برآورد:</strong> چاپ و پشت انتخاب‌شده (PVC یا MDF) براساس مترمربع؛ دوخت براساس متر محیط؛ کنجی چهار عدد برای گوشه‌ها و یک عدد برای هر ضلع بلندتر از طول شاخهٔ فریم‌لس در تنظیمات؛ تعداد شاخهٔ فریم‌لس و پرت واقعی برش از ابعاد و طول شاخه محاسبه می‌شود؛ سیم به‌اندازهٔ یک طول و یک عرض؛ شاخه‌های SMD با فاصلهٔ نصب و ترانس براساس توان مصرفی همراه با درصد رزرو.</div>
                <div class="manager-pricing-error" data-pricing-error role="alert" hidden></div>
                <section class="manager-pricing-result" data-pricing-result aria-live="polite">
                    <div><span>مساحت</span><strong data-price-area>—</strong></div>
                    <div><span>متر محیط</span><strong data-price-perimeter>—</strong></div>
                    <div><span>چاپ تکستایل</span><strong data-price-textile>—</strong></div>
                    <div><span>دوخت</span><strong data-price-stitching>—</strong></div>
                    <div><span>پشت PVC</span><strong data-price-pvc>—</strong></div>
                    <div><span>MDF</span><strong data-price-mdf>—</strong></div>
                    <div><span>شاخه فریم‌لس</span><strong data-price-frameless>—</strong></div>
                    <div><span>مصرف SMD</span><strong data-price-smd>—</strong></div>
                    <div><span>ترانس پیشنهادی</span><strong data-price-transformer>—</strong></div>
                    <div><span>سیم</span><strong data-price-wire>—</strong></div>
                    <div><span>کنجی</span><strong data-price-corner-connectors>—</strong></div>
                    <div><span>نصب</span><strong data-price-installation>—</strong></div>
                    <div><span>ایاب و ذهاب</span><strong data-price-travel>—</strong></div>
                    <div><span>جمع هزینه</span><strong data-price-subtotal>۰ ریال</strong></div>
                    <div><span>مبلغ سود</span><strong data-price-profit>۰ ریال</strong></div>
                    <div class="manager-pricing-result__final"><span>قیمت نهایی</span><strong data-price-final>۰ ریال</strong></div>
                </section>
            </form>
        </div>
    <?php elseif ($calculator === 'composite'):
        $settings = zigurat_get_composite_pricing_settings();
        $last_values = zigurat_get_composite_last_values();
        $saved_estimate_page = function_exists('zigurat_get_pricing_estimate_page')
            ? zigurat_get_pricing_estimate_page(1, 10, '', 'composite')
            : array('records'=>array(),'total'=>0,'page'=>1,'pages'=>1);
        $saved_estimates = $saved_estimate_page['records'];
        $pricing_status = isset($_GET['pricing-status']) ? sanitize_key(wp_unslash($_GET['pricing-status'])) : '';
    ?>
        <header class="manager-pricing__heading">
            <span>برآورد محصول</span>
            <h2 id="manager-pricing-title">محاسبه قیمت تابلو کامپوزیت</h2>
            <p>تابلو به نما، آبچکان، زیر و یک یا دو بغل تفکیک می‌شود و قطعات روی ورق استاندارد کامپوزیت ۳۲۰×۱۲۵ سانتی‌متر چیده می‌شوند.</p>
        </header>

        <div class="manager-pricing-layout">
            <aside class="manager-pricing-rates">
                <h3>تنظیم نرخ‌های محاسبه</h3>
                <p>این نرخ‌ها به ریال ذخیره می‌شوند و تا زمان ویرایش بعدی باقی می‌مانند.</p>
                <form data-pricing-rates-form="composite" data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-rates-nonce="<?php echo esc_attr(wp_create_nonce('zigurat_composite_rates')); ?>">
                    <label>قیمت کامپوزیت هر مترمربع (ریال)
                        <input name="composite_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['composite_rate']); ?>" required>
                    </label>
                    <label>دستمزد نصاب هر مترمربع (ریال)
                        <input name="installer_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['installer_rate']); ?>" required>
                    </label>
                    <label>هزینه آهن هر مترمربع (ریال)
                        <input name="iron_rate" type="text" inputmode="numeric" data-money-input data-calculator-input data-calculator-label="هزینه آهن هر مترمربع" value="<?php echo esc_attr((int) $settings['iron_rate']); ?>" required>
                    </label>
                    <label>لوازم مصرفی هر مترمربع (ریال)
                        <input name="supplies_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['supplies_rate']); ?>" required>
                    </label>
                    <small class="manager-pricing-rates__status <?php echo $pricing_status === 'saved' ? 'is-saved' : ($pricing_status ? 'is-error' : ''); ?>" data-pricing-rates-status role="<?php echo $pricing_status && $pricing_status !== 'saved' ? 'alert' : 'status'; ?>"><?php echo $pricing_status === 'saved' ? 'نرخ‌های پایه کامپوزیت با موفقیت ذخیره شدند.' : ($pricing_status ? 'ذخیره نرخ‌ها انجام نشد؛ دوباره تلاش کنید.' : 'تغییر نرخ‌ها به‌صورت خودکار ذخیره می‌شود.'); ?></small>
                </form>
                <?php if (!empty($settings['updated_at'])): ?><small class="manager-pricing-rates__updated">آخرین به‌روزرسانی: <?php echo esc_html($settings['updated_at']); ?></small><?php endif; ?>
            </aside>

            <form class="manager-composite-calculator" data-composite-calculator data-iron-rate="<?php echo esc_attr((int) $settings['iron_rate']); ?>" data-composite-rate="<?php echo esc_attr((int) $settings['composite_rate']); ?>" data-installer-rate="<?php echo esc_attr((int) $settings['installer_rate']); ?>" data-supplies-rate="<?php echo esc_attr((int) $settings['supplies_rate']); ?>" data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-values-nonce="<?php echo esc_attr(wp_create_nonce('zigurat_composite_last_values')); ?>" data-estimates-nonce="<?php echo esc_attr(wp_create_nonce('zigurat_pricing_estimates')); ?>">
                <div class="manager-composite-fields">
                    <div class="manager-composite-dimensions">
                        <div class="manager-composite-dimensions__heading"><strong>ابعاد تابلو</strong><small>طول آبچکان و زیر تابلو برابر طول تابلو است.</small></div>
                        <label>طول تابلو (سانتی‌متر) *<input name="length" type="text" inputmode="decimal" value="<?php echo $last_values['length'] > 0 ? esc_attr($last_values['length']) : ''; ?>" placeholder="مثلاً ۶۵۰" required></label>
                        <label>ارتفاع نما (سانتی‌متر) *<input name="width" type="text" inputmode="decimal" value="<?php echo $last_values['width'] > 0 ? esc_attr($last_values['width']) : ''; ?>" placeholder="مثلاً ۱۲۰" required></label>
                        <label>عرض آبچکان (سانتی‌متر)<input name="drip_depth" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['drip_depth']); ?>" placeholder="مثلاً ۴۰"></label>
                        <label>عرض زیر تابلو (سانتی‌متر)<input name="bottom_depth" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['bottom_depth']); ?>" placeholder="مثلاً ۴۰"></label>
                        <div class="manager-composite-side-field">
                            <div class="manager-composite-side-field__heading">
                                <label for="composite-side-depth">عرض بغل تابلو (سانتی‌متر)</label>
                                <label class="manager-pricing-check manager-composite-side-count">
                                    <input name="side_count" type="checkbox" value="2" <?php checked((int) $last_values['side_count'], 2); ?> aria-label="محاسبه دو بغل تابلو">
                                    <span data-composite-side-count-label><?php echo (int) $last_values['side_count'] === 1 ? 'یک بغل' : 'دو بغل'; ?></span>
                                </label>
                            </div>
                            <input id="composite-side-depth" name="side_depth" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['side_depth']); ?>" placeholder="مثلاً ۴۰">
                        </div>
                        <fieldset class="manager-composite-drip-ends">
                            <legend>خم ابتدا و انتهای آبچکان (سانتی‌متر)</legend>
                            <div class="manager-composite-drip-ends__diagram">
                                <label><span>خم ابتدا</span><input name="drip_start_fold" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['drip_start_fold']); ?>"></label>
                                <div aria-hidden="true"><span>طول تابلو</span><i>شیارهای وسط بدون خم</i></div>
                                <label><span>خم انتها</span><input name="drip_end_fold" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['drip_end_fold']); ?>"></label>
                            </div>
                            <small>این دو مقدار فقط به ابتدا و انتهای کل آبچکان اضافه می‌شوند و روی شیارهای میانی تکرار نمی‌شوند.</small>
                        </fieldset>
                        <fieldset class="manager-composite-folds">
                            <legend>خم نمای تابلو (سانتی‌متر)</legend>
                            <div class="manager-composite-folds__diagram">
                                <label class="is-top"><span>خم بالا</span><input name="fold_top" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['fold_top']); ?>"></label>
                                <label class="is-right"><span>خم راست</span><input name="fold_right" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['fold_right']); ?>"></label>
                                <div class="manager-composite-folds__sheet" aria-hidden="true"><span>ورق</span></div>
                                <label class="is-left"><span>خم چپ</span><input name="fold_left" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['fold_left']); ?>"></label>
                                <label class="is-bottom"><span>خم پایین</span><input name="fold_bottom" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['fold_bottom']); ?>"></label>
                            </div>
                            <small>این خم‌ها فقط روی نمای تابلو اعمال می‌شوند. آبچکان و بغل‌های تابلو بدون خم محاسبه می‌شوند.</small>
                        </fieldset>
                        <fieldset class="manager-composite-folds manager-composite-folds--bottom">
                            <legend>خم زیر تابلو (سانتی‌متر)</legend>
                            <div class="manager-composite-folds__diagram">
                                <label class="is-top"><span>خم بالای زیر تابلو</span><input name="bottom_fold_top" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['bottom_fold_top']); ?>"></label>
                                <label class="is-right"><span>خم راست</span><input name="bottom_fold_right" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['bottom_fold_right']); ?>"></label>
                                <div class="manager-composite-folds__sheet" aria-hidden="true"><span>زیر تابلو</span></div>
                                <label class="is-left"><span>خم چپ</span><input name="bottom_fold_left" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['bottom_fold_left']); ?>"></label>
                                <label class="is-bottom"><span>خم پایین زیر تابلو</span><input name="bottom_fold_bottom" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['bottom_fold_bottom']); ?>"></label>
                            </div>
                            <small>این خم‌ها فقط روی قطعات زیر تابلو اعمال می‌شوند. آبچکان بدون خم محاسبه می‌شود.</small>
                        </fieldset>
                    </div>
                    <label>کرایه (ریال)<input name="freight" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $last_values['freight']); ?>"></label>
                    <label>هزینه آهن‌کشی جهت مهار تابلو (ریال)<input name="bracing_cost" type="text" inputmode="numeric" data-money-input data-calculator-input data-calculator-label="هزینه آهن‌کشی مهار" value="<?php echo esc_attr((int) $last_values['bracing_cost']); ?>"></label>
                    <label>درصد سود<input name="profit_percent" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['profit_percent']); ?>" placeholder="مثلاً ۲۵"></label>

                    <label>درصد بیمه و مالیات
                        <input name="insurance_tax_percent" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['insurance_tax_percent']); ?>" placeholder="اگر لازم نیست صفر بگذارید">
                    </label>
                </div>
                <small class="manager-pricing-autosave">آخرین ابعاد، مبنای هزینه‌ها، کرایه، هزینه آهن‌کشی مهار، درصد سود و درصد مشترک بیمه و مالیات به‌صورت خودکار ذخیره می‌شوند.</small>
                <div class="manager-pricing-error" data-composite-error role="alert" hidden></div>
                <section class="manager-pricing-result manager-pricing-result--composite" data-composite-result aria-live="polite">
                    <div class="manager-pricing-result__full manager-pricing-basis-help"><strong>مبنای هر هزینه را از کشویی کوچک کنار نام آن انتخاب کنید.</strong><span><i class="is-visible-area"></i> آبی: کل سطوح &nbsp; <i class="is-purchased-area"></i> سبز: ورق‌های کامل مصرفی</span></div>
                    <div><span>مساحت نما</span><strong data-composite-face-area>—</strong></div>
                    <div class="manager-pricing-basis-reference is-visible-area"><span>مساحت کل سطوح</span><strong data-composite-area>—</strong></div>
                    <div><span>مساحت برش با لبه نصب</span><strong data-composite-cut-area>—</strong></div>
                    <div><span>مصرف و پرت ورق</span><strong data-composite-utilization>—</strong></div>
                    <div class="manager-pricing-result__full manager-pricing-basis-reference is-purchased-area"><span>تعداد ورق ۳۲۰×۱۲۵ سانتی‌متر</span><strong data-composite-sheet-count>۰</strong></div>
                    <div class="manager-pricing-result__pair-start"><span>هزینه کامپوزیت</span><strong data-composite-sheet>۰ ریال</strong></div>
                    <div class="manager-pricing-basis-cost <?php echo $last_values['iron_basis'] === 'visible_area' ? 'is-visible-area' : 'is-purchased-area'; ?>" data-composite-basis-card="iron"><span class="manager-pricing-basis-control">هزینه آهن<select name="iron_basis" aria-label="مبنای محاسبه هزینه آهن"><option value="purchased_area" <?php selected($last_values['iron_basis'], 'purchased_area'); ?>>ورق مصرفی</option><option value="visible_area" <?php selected($last_values['iron_basis'], 'visible_area'); ?>>کل سطوح</option></select></span><strong data-composite-iron>۰ ریال</strong></div>
                    <div class="manager-pricing-result__pair-start manager-pricing-basis-cost <?php echo $last_values['installer_basis'] === 'visible_area' ? 'is-visible-area' : 'is-purchased-area'; ?>" data-composite-basis-card="installer"><span class="manager-pricing-basis-control">دستمزد نصاب<select name="installer_basis" aria-label="مبنای محاسبه دستمزد نصاب"><option value="purchased_area" <?php selected($last_values['installer_basis'], 'purchased_area'); ?>>ورق مصرفی</option><option value="visible_area" <?php selected($last_values['installer_basis'], 'visible_area'); ?>>کل سطوح</option></select></span><strong data-composite-installer>۰ ریال</strong></div>
                    <div class="manager-pricing-basis-cost <?php echo $last_values['supplies_basis'] === 'visible_area' ? 'is-visible-area' : 'is-purchased-area'; ?>" data-composite-basis-card="supplies"><span class="manager-pricing-basis-control">لوازم مصرفی<select name="supplies_basis" aria-label="مبنای محاسبه لوازم مصرفی"><option value="purchased_area" <?php selected($last_values['supplies_basis'], 'purchased_area'); ?>>ورق مصرفی</option><option value="visible_area" <?php selected($last_values['supplies_basis'], 'visible_area'); ?>>کل سطوح</option></select></span><strong data-composite-supplies>۰ ریال</strong></div>
                    <div class="manager-pricing-result__pair-start"><span>آهن‌کشی جهت مهار تابلو</span><strong data-composite-bracing>۰ ریال</strong></div>
                    <div><span>کرایه</span><strong data-composite-freight>۰ ریال</strong></div>
                    <div class="manager-pricing-result__full"><span>جمع هزینه پایه</span><strong data-composite-base>۰ ریال</strong></div>
                    <div class="manager-pricing-result__full"><span>مبلغ سود</span><strong data-composite-profit>۰ ریال</strong></div>
                    <div class="manager-pricing-result__full"><span>مبلغ بیمه و مالیات</span><strong data-composite-insurance-tax>۰ ریال</strong></div>
                    <div class="manager-pricing-result__final"><span>قیمت نهایی</span><strong data-composite-final>۰ ریال</strong></div>
                    <div class="manager-pricing-result__full"><span>قیمت نهایی هر مترمربع ورق مصرفی</span><strong data-composite-sheet-unit>۰ ریال</strong></div>
                    <div class="manager-pricing-result__full"><span>قیمت نهایی هر مترمربع کل سطوح</span><strong data-composite-surface-unit>۰ ریال</strong></div>
                </section>
                <section class="manager-composite-layout" data-composite-layout hidden>
                    <header><div><strong>چیدمان ورق کامپوزیت</strong><small>ابعاد ورق: طول ۳۲۰ × عرض ۱۲۵ سانتی‌متر — در ابعاد قطعات، عدد اول طول افقی و عدد دوم عرض عمودی است</small><em data-composite-face-direction></em><em data-composite-drip-direction></em><em data-composite-bottom-direction></em></div><div class="manager-composite-legend"><span class="is-face">نما</span><span class="is-drip">آبچکان</span><span class="is-bottom">زیر</span><span class="is-side">بغل</span></div></header>
                    <figure class="manager-composite-overview"><figcaption>نمای یکپارچه قطعات تابلو</figcaption><img data-composite-overview alt="نمای یکپارچه نما، آبچکان، زیر و بغل‌های تابلو"></figure>
                    <div class="manager-composite-sheets" data-composite-sheets></div>
                    <div class="manager-composite-parts" data-composite-parts></div>
                </section>
                <section class="manager-pricing-estimate-editor no-print" data-composite-estimate-editor>
                    <div><label>نام پروژه برای ذخیره این محاسبه<input name="estimate_project_name" type="text" maxlength="191" placeholder="مثلاً تابلو کامپوزیت فروشگاه"></label><input name="estimate_id" type="hidden" value="0"><small data-composite-estimate-mode>به‌عنوان یک برآورد جدید ذخیره می‌شود.</small></div>
                    <div class="manager-pricing-estimate-editor__actions"><button type="button" data-composite-estimate-save>ذخیره محاسبه</button><button type="button" data-composite-estimate-new hidden>ایجاد نسخه جدید</button><button type="button" data-composite-estimate-print-customer>چاپ مشتری بدون قیمت</button><button type="button" data-composite-estimate-print>چاپ داخلی با قیمت</button></div>
                    <p data-composite-estimate-status role="status"></p>
                </section>
            </form>
        </div>
        <section class="manager-pricing-estimates no-print" data-composite-estimates data-current-page="<?php echo esc_attr($saved_estimate_page['page']); ?>" data-total-pages="<?php echo esc_attr($saved_estimate_page['pages']); ?>">
            <header><div><span>سوابق قیمت‌گذاری</span><h3>برآوردهای کامپوزیت ذخیره‌شده</h3></div><strong data-composite-estimate-count><?php echo esc_html(number_format_i18n($saved_estimate_page['total'])); ?> مورد</strong></header>
            <div class="manager-pricing-estimates__toolbar"><label>جستجو در نام پروژه<input type="search" data-composite-estimate-search placeholder="نام پروژه را بنویسید…" autocomplete="off"></label><button type="button" data-composite-estimate-search-clear hidden>پاک‌کردن جستجو</button></div>
            <div class="manager-pricing-estimates__list" data-composite-estimate-list>
                <?php if (!$saved_estimates): ?><p class="manager-pricing-estimates__empty">هنوز محاسبه کامپوزیتی ذخیره نشده است.</p><?php else: foreach ($saved_estimates as $estimate): ?>
                    <article data-estimate-id="<?php echo esc_attr($estimate['id']); ?>"><div><strong><?php echo esc_html($estimate['project_name']); ?></strong><small>آخرین تغییر: <?php echo esc_html($estimate['modified']); ?></small></div><b><?php echo esc_html(number_format_i18n($estimate['final_price'])); ?> ریال<small><?php echo esc_html(number_format_i18n($estimate['purchased_area'], 2)); ?> مترمربع ورق · <?php echo esc_html(number_format_i18n($estimate['price_per_purchased_sqm'])); ?> ریال/مترمربع</small><small><?php echo esc_html(number_format_i18n($estimate['visible_area'], 2)); ?> مترمربع سطوح · <?php echo esc_html(number_format_i18n($estimate['price_per_visible_sqm'])); ?> ریال/مترمربع</small></b><div class="manager-pricing-estimates__actions"><button type="button" data-composite-estimate-load="<?php echo esc_attr($estimate['id']); ?>">بازکردن و ویرایش</button><button type="button" data-composite-estimate-print-customer-saved="<?php echo esc_attr($estimate['id']); ?>">چاپ مشتری</button><button type="button" data-composite-estimate-print-saved="<?php echo esc_attr($estimate['id']); ?>">چاپ داخلی</button></div></article>
                <?php endforeach; endif; ?>
            </div>
            <p class="manager-pricing-estimates__status" data-composite-estimate-list-status role="status"></p>
            <nav class="manager-pricing-estimates__pagination" aria-label="صفحه‌بندی برآوردهای کامپوزیت"><button type="button" data-composite-estimate-page="prev" <?php disabled($saved_estimate_page['page'] <= 1); ?>>صفحه قبل</button><span data-composite-estimate-page-label>صفحه <?php echo esc_html(number_format_i18n($saved_estimate_page['page'])); ?> از <?php echo esc_html(number_format_i18n($saved_estimate_page['pages'])); ?></span><button type="button" data-composite-estimate-page="next" <?php disabled($saved_estimate_page['page'] >= $saved_estimate_page['pages']); ?>>صفحه بعد</button></nav>
        </section>
    <?php elseif ($calculator === 'flexi'):
        $settings = zigurat_get_flexi_pricing_settings();
        $last_values = zigurat_get_flexi_last_values();
        $iron_types = zigurat_flexi_iron_types();
        $bracing_iron_types = zigurat_flexi_bracing_iron_types();
        if (!isset($iron_types[$last_values['iron_type']])) {
            $last_values['iron_type'] = 'custom';
        }
        if (!isset($bracing_iron_types[$last_values['bracing_iron_type']])) {
            $last_values['bracing_iron_type'] = 'custom';
        }
    ?>
        <header class="manager-pricing__heading">
            <span>برآورد محصول</span>
            <h2 id="manager-pricing-title">محاسبه قیمت تابلو فلکسی</h2>
            <p>ابعاد خرید واقعی رول و شاخه‌ها رو به بالا گرد می‌شوند تا پرت فلکسی، سپری، نوار مغزی و کاور در قیمت نهایی محاسبه شود. آهن دور قاب و تودلی‌های لازم نیز براساس ابعاد و نوع قوطی محاسبه می‌شوند.</p>
        </header>

        <div class="manager-pricing-layout manager-pricing-layout--flexi">
            <aside class="manager-pricing-rates">
                <h3>نرخ‌های پایه و ابعاد بازار</h3>
                <p>همه نرخ‌ها بعد از تغییر به‌صورت خودکار ذخیره می‌شوند.</p>
                <form data-pricing-rates-form="flexi" data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-rates-nonce="<?php echo esc_attr(wp_create_nonce('zigurat_flexi_rates')); ?>">
                    <label>قیمت فلکسی هر مترمربع (ریال)<input name="flex_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['flex_rate']); ?>"></label>
                    <label>عرض رول‌های موجود بازار (متر)<input name="roll_widths" type="text" inputmode="decimal" dir="ltr" value="<?php echo esc_attr($settings['roll_widths']); ?>" placeholder="1, 1.5, 2, 2.5, 3, 3.2"><small>عرض‌ها را با ویرگول جدا کنید.</small></label>
                    <label>قیمت هر متر سپری (ریال)<input name="separator_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['separator_rate']); ?>"></label>
                    <label>قیمت هر شاخه نوار مغزی ۱٫۸ متری (ریال)<input name="core_branch_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['core_branch_rate']); ?>"></label>
                    <label>قیمت هر متر چسب دوطرفه (ریال)<input name="tape_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['tape_rate']); ?>"></label>
                    <label>قیمت هر کلیپس (ریال)<input name="clip_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['clip_rate']); ?>"></label>
                    <label>قیمت هر شاخه کاور ۲٫۵ متری (ریال)<input name="cover_branch_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['cover_branch_rate']); ?>"></label>
                    <label>دستمزد نصاب هر مترمربع (ریال)<input name="installer_rate" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['installer_rate']); ?>"></label>
                    <label>قیمت روز هر کیلو آهن (ریال)<input name="iron_price_per_kg" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $settings['iron_price_per_kg']); ?>"></label>
                    <small class="manager-pricing-rates__status" data-pricing-rates-status role="status">تغییر نرخ‌ها به‌صورت خودکار ذخیره می‌شود.</small>
                </form>
                <?php if (!empty($settings['updated_at'])): ?><small class="manager-pricing-rates__updated">آخرین به‌روزرسانی: <?php echo esc_html($settings['updated_at']); ?></small><?php endif; ?>
            </aside>

            <form class="manager-flexi-calculator" data-flexi-calculator
                data-flex-rate="<?php echo esc_attr((int) $settings['flex_rate']); ?>"
                data-roll-widths="<?php echo esc_attr($settings['roll_widths']); ?>"
                data-separator-rate="<?php echo esc_attr((int) $settings['separator_rate']); ?>"
                data-core-branch-rate="<?php echo esc_attr((int) $settings['core_branch_rate']); ?>"
                data-tape-rate="<?php echo esc_attr((int) $settings['tape_rate']); ?>"
                data-clip-rate="<?php echo esc_attr((int) $settings['clip_rate']); ?>"
                data-cover-branch-rate="<?php echo esc_attr((int) $settings['cover_branch_rate']); ?>"
                data-installer-rate="<?php echo esc_attr((int) $settings['installer_rate']); ?>"
                data-iron-price-per-kg="<?php echo esc_attr((int) $settings['iron_price_per_kg']); ?>"
                data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                data-estimates-nonce="<?php echo esc_attr(wp_create_nonce('zigurat_pricing_estimates')); ?>"
                data-values-nonce="<?php echo esc_attr(wp_create_nonce('zigurat_flexi_last_values')); ?>">
                <div class="manager-flexi-fields">
                    <label>طول تابلو (سانتی‌متر) *<input name="length" type="text" inputmode="decimal" value="<?php echo $last_values['length_cm'] > 0 ? esc_attr($last_values['length_cm']) : ''; ?>" placeholder="مثلاً ۶۵۰" required></label>
                    <label>عرض تابلو (سانتی‌متر) *<input name="width" type="text" inputmode="decimal" value="<?php echo $last_values['width_cm'] > 0 ? esc_attr($last_values['width_cm']) : ''; ?>" placeholder="مثلاً ۱۲۰" required></label>
                    <label>اضافه چاپ فلکسی از هر طرف
                        <select name="flex_margin_cm">
                            <?php foreach (array(7, 8, 9, 10) as $margin_cm): ?><option value="<?php echo esc_attr($margin_cm); ?>" <?php selected((float) $last_values['flex_margin_cm'], $margin_cm); ?>><?php echo esc_html(number_format_i18n($margin_cm)); ?> سانتی‌متر</option><?php endforeach; ?>
                        </select>
                    </label>
                    <label>نوع آهن فریم تابلو
                        <select name="iron_type">
                            <?php foreach ($iron_types as $type_key => $type_data): ?><option value="<?php echo esc_attr($type_key); ?>" data-branch-weight="<?php echo esc_attr($type_data['branch_weight']); ?>" <?php selected($last_values['iron_type'], $type_key); ?>><?php echo esc_html($type_data['label']); ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label>وزن شاخه ۶ متری آهن فریم (کیلوگرم)<input name="iron_branch_weight" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['iron_branch_weight']); ?>"><small>وزن پیشنهادی با انتخاب نوع قوطی وارد می‌شود و قابل ویرایش است.</small></label>
                    <label>نوع آهن مهار تابلو
                        <select name="bracing_iron_type">
                            <?php foreach ($bracing_iron_types as $type_key => $type_data): ?><option value="<?php echo esc_attr($type_key); ?>" data-branch-weight="<?php echo esc_attr($type_data['branch_weight']); ?>" <?php selected($last_values['bracing_iron_type'], $type_key); ?>><?php echo esc_html($type_data['label']); ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label>طول آهن مهار موردنیاز (متر)<input name="bracing_iron_length" type="text" inputmode="decimal" placeholder="مثلاً ۱۲.۵"><small>در صورت نیاز نداشتن به مهار، این فیلد را خالی بگذارید.</small></label>
                    <label>وزن شاخه ۶ متری آهن مهار (کیلوگرم)<input name="bracing_iron_branch_weight" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['bracing_iron_branch_weight']); ?>"></label>
                    <label>کرایه (ریال)<input name="freight" type="text" inputmode="numeric" data-money-input value="<?php echo esc_attr((int) $last_values['freight']); ?>"></label>
                    <label>درصد سود<input name="profit_percent" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['profit_percent']); ?>"></label>
                    <label>درصد بیمه<input name="insurance_percent" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['insurance_percent']); ?>" placeholder="اگر لازم نیست صفر بگذارید"></label>
                    <label>درصد مالیات<input name="tax_percent" type="text" inputmode="decimal" value="<?php echo esc_attr($last_values['tax_percent']); ?>" placeholder="اگر لازم نیست صفر بگذارید"></label>
                </div>
                <small class="manager-pricing-autosave">مقدار اضافه چاپ فلکسی، نوع و وزن شاخه آهن فریم و مهار، کرایه، سود، بیمه و مالیات به‌صورت خودکار ذخیره می‌شوند. طول مهار مخصوص همین محاسبه است.</small>
                <div class="manager-pricing-formula"><strong>منطق آهن‌کشی:</strong> برای طول بیشتر از ۱٫۵ متر، تودلی‌ها با فاصله حداکثر یک متر و برای ارتفاع بیشتر از ۲ متر با فاصله حداکثر دو متر محاسبه می‌شوند. آهن مهار از طول واردشده محاسبه می‌شود؛ فریم و مهار هر دو به شاخه‌های ۶ متری رو به بالا گرد می‌شوند.</div>
                <div class="manager-pricing-error" data-flexi-error role="alert" hidden></div>
                <section class="manager-pricing-result manager-pricing-result--flexi" data-flexi-result aria-live="polite">
                    <figure class="manager-flexi-frame" data-flexi-frame hidden>
                        <figcaption>نمای روبه‌روی آهن‌کشی فریم</figcaption>
                        <div class="manager-flexi-frame__outline" data-flexi-frame-outline aria-hidden="true"></div>
                        <p data-flexi-frame-dimensions></p>
                        <p data-flexi-frame-members></p>
                    </figure>
                    <div><span>مساحت واقعی تابلو</span><strong data-flexi-area>—</strong></div>
                    <div><span>محیط تابلو</span><strong data-flexi-perimeter>—</strong></div>
                    <div><span>چاپ فلکسی</span><strong data-flexi-plan>—</strong></div>
                    <div><span>سپری و پرت آن</span><strong data-flexi-separator>—</strong></div>
                    <div><span>نوار مغزی و پرت آن</span><strong data-flexi-core>—</strong></div>
                    <div><span>چسب دوطرفه</span><strong data-flexi-tape>—</strong></div>
                    <div><span>کلیپس هر ۱۵ سانتی‌متر</span><strong data-flexi-clips>—</strong></div>
                    <div><span>کاور و پرت آن</span><strong data-flexi-cover>—</strong></div>
                    <div data-flexi-price-row><span>هزینه نصاب</span><strong data-flexi-installer>۰ ریال</strong></div>
                    <div><span>تودلی‌های فریم</span><strong data-flexi-braces>—</strong></div>
                    <div><span>آهن فریم تابلو</span><strong data-flexi-iron>—</strong></div>
                    <div><span>مصرف آهن فریم در هر مترمربع</span><strong data-flexi-iron-unit>—</strong></div>
                    <div><span>آهن مهار تابلو</span><strong data-flexi-bracing-iron>در نظر گرفته نشده</strong></div>
                    <div data-flexi-price-row><span>کرایه</span><strong data-flexi-freight>۰ ریال</strong></div>
                    <div data-flexi-price-row><span>جمع هزینه پایه</span><strong data-flexi-base>۰ ریال</strong></div>
                    <div data-flexi-price-row><span>مبلغ سود</span><strong data-flexi-profit>۰ ریال</strong></div>
                    <div data-flexi-price-row><span>مبلغ بیمه</span><strong data-flexi-insurance>۰ ریال</strong></div>
                    <div data-flexi-price-row><span>مبلغ مالیات</span><strong data-flexi-tax>۰ ریال</strong></div>
                    <div data-flexi-price-row><span>قیمت نهایی هر مترمربع</span><strong data-flexi-unit>۰ ریال</strong></div>
                    <div class="manager-pricing-result__final" data-flexi-price-row><span>قیمت نهایی تابلو فلکسی</span><strong data-flexi-final>۰ ریال</strong></div>
                </section>
                <div class="manager-pricing-estimate-editor">
                    <label>نام پروژه برای ذخیره این محاسبه
                        <input type="text" name="estimate_project_name" maxlength="180" placeholder="مثلاً تابلو فلکسی فروشگاه">
                        <small data-flexi-estimate-mode>به‌عنوان یک برآورد جدید ذخیره می‌شود.</small>
                    </label>
                    <div class="manager-pricing-estimate-editor__actions">
                        <button type="button" data-flexi-estimate-save>ذخیره محاسبه</button>
                        <button type="button" data-flexi-estimate-new hidden>ایجاد نسخه جدید</button>
                        <button type="button" data-flexi-print="customer">چاپ مشتری بدون قیمت</button>
                        <button type="button" data-flexi-print="internal">چاپ داخلی با قیمت</button>
                    </div>
                </div>
                <p class="manager-pricing-estimates__status" data-flexi-estimate-status role="status"></p>
            </form>
        </div>
        <section class="manager-pricing-estimates no-print" data-flexi-estimates>
            <header><div><span>سوابق قیمت‌گذاری</span><h3>برآوردهای فلکسی ذخیره‌شده</h3></div><strong data-flexi-estimate-count></strong></header>
            <div class="manager-pricing-estimates__toolbar"><label>جستجو در نام پروژه<input type="search" data-flexi-estimate-search placeholder="نام پروژه را بنویسید…" autocomplete="off"></label><button type="button" data-flexi-estimate-clear hidden>پاک‌کردن جستجو</button></div>
            <div class="manager-pricing-estimates__list" data-flexi-estimate-list></div>
            <p class="manager-pricing-estimates__status" data-flexi-estimate-list-status role="status"></p>
            <nav class="manager-pricing-estimates__pagination" aria-label="صفحه‌بندی برآوردهای فلکسی"><button type="button" data-flexi-estimate-page="-1" disabled>صفحه قبل</button><span data-flexi-estimate-page-label></span><button type="button" data-flexi-estimate-page="1" disabled>صفحه بعد</button></nav>
        </section>
    <?php endif; ?>
</section>
