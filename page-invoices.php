<?php
/* Template Name: Invoices */
if (!defined('ABSPATH')) { exit; }
zigurat_require_manager();

$brand = isset($_REQUEST['invoice_brand']) ? sanitize_key(wp_unslash($_REQUEST['invoice_brand'])) : (isset($_REQUEST['brand']) ? sanitize_key(wp_unslash($_REQUEST['brand'])) : '');
$view = isset($_REQUEST['invoice_view']) ? sanitize_key(wp_unslash($_REQUEST['invoice_view'])) : (isset($_REQUEST['view']) ? sanitize_key(wp_unslash($_REQUEST['view'])) : '');
$invoice_list_sort_selection = zigurat_invoice_resolve_user_sort(
    $_GET['sort'] ?? null,
    $_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'list' && is_string($_GET['invoice_sort_nonce'] ?? null)
        ? wp_unslash($_GET['invoice_sort_nonce']) : ''
);
$document_type = isset($_REQUEST['invoice_type']) ? sanitize_key(wp_unslash($_REQUEST['invoice_type'])) : (isset($_REQUEST['type']) ? sanitize_key(wp_unslash($_REQUEST['type'])) : 'proforma');
$edit_id = isset($_REQUEST['invoice_edit']) ? absint($_REQUEST['invoice_edit']) : (isset($_REQUEST['edit']) ? absint($_REQUEST['edit']) : 0);
$from_proforma_id = isset($_REQUEST['invoice_from_proforma'])
    ? absint($_REQUEST['invoice_from_proforma'])
    : absint($_REQUEST['source_proforma_id'] ?? 0);
$branch_from_id = isset($_REQUEST['invoice_branch_from'])
    ? absint($_REQUEST['invoice_branch_from'])
    : absint($_REQUEST['branch_source_id'] ?? 0);
$correction_from_id = isset($_REQUEST['invoice_correction_from'])
    ? absint($_REQUEST['invoice_correction_from'])
    : absint($_REQUEST['correction_source_id'] ?? 0);
$copy_from_id = isset($_REQUEST['invoice_copy_from'])
    ? absint($_REQUEST['invoice_copy_from'])
    : absint($_REQUEST['copy_from'] ?? ($_REQUEST['copied_from_invoice_id'] ?? 0));
$form_error = null;
$settings_error = null;
$list_error = null;
$invoice_status_return_url = static function ($fallback) {
    $posted_url = isset($_POST['invoice_return_url']) && is_string($_POST['invoice_return_url'])
        ? esc_url_raw(wp_unslash($_POST['invoice_return_url']))
        : '';
    $validated_url = $posted_url !== '' ? wp_validate_redirect($posted_url, '') : '';
    return $validated_url !== '' ? $validated_url : $fallback;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_invoice'])) {
    $delete_invoice_id = absint($_POST['invoice_id'] ?? 0);
    $nonce = isset($_POST['invoice_delete_nonce']) ? sanitize_text_field(wp_unslash($_POST['invoice_delete_nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'zigurat_delete_invoice_' . $delete_invoice_id)) {
        $list_error = new WP_Error('invalid_nonce', 'درخواست حذف معتبر نیست؛ صفحه را تازه‌سازی کنید.');
    } else {
        $deleted_invoice = zigurat_invoice_delete($delete_invoice_id);
        if (is_wp_error($deleted_invoice)) {
            $list_error = $deleted_invoice;
        } else {
            $return_url = $invoice_status_return_url(zigurat_invoice_page_url(array('brand'=>$deleted_invoice->brand,'view'=>'list')));
            $return_url = preg_replace('/#.*$/', '', add_query_arg('invoice-status', 'deleted', $return_url));
            wp_safe_redirect($return_url);
            exit;
        }
    }
    $invoice_for_list = zigurat_invoice_get($delete_invoice_id);
    $brand = $invoice_for_list ? $invoice_for_list->brand : $brand;
    $view = 'list';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_invoice'])) {
    $trash_id = absint($_POST['trash_id'] ?? 0);
    $trash_record = zigurat_invoice_trash_get_record($trash_id);
    if ($trash_record) {
        $brand = $trash_record->brand;
    }
    $nonce = isset($_POST['invoice_restore_nonce']) ? sanitize_text_field(wp_unslash($_POST['invoice_restore_nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'zigurat_restore_invoice_' . $trash_id)) {
        $list_error = new WP_Error('invalid_nonce', 'درخواست بازیابی معتبر نیست؛ صفحه را تازه‌سازی کنید.');
    } else {
        $restore_with_new_number = !empty($_POST['restore_with_new_number']);
        $restored_invoice = zigurat_invoice_restore_from_trash($trash_id, $restore_with_new_number);
        if (is_wp_error($restored_invoice)) {
            $list_error = $restored_invoice;
        } else {
            $restore_status = !empty($restored_invoice->_restored_with_new_number) ? 'restored-renumbered' : 'restored';
            wp_safe_redirect(add_query_arg(array(
                'invoice-status' => $restore_status,
                'restored-number' => zigurat_invoice_object_number($restored_invoice),
            ), zigurat_invoice_page_url(array('brand'=>$restored_invoice->brand, 'view'=>'trash'))));
            exit;
        }
    }
    $view = 'trash';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_invoice_permanently'])) {
    $trash_id = absint($_POST['trash_id'] ?? 0);
    $trash_record = zigurat_invoice_trash_get_record($trash_id);
    if ($trash_record) {
        $brand = $trash_record->brand;
    }
    $nonce = isset($_POST['invoice_permanent_delete_nonce']) ? sanitize_text_field(wp_unslash($_POST['invoice_permanent_delete_nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'zigurat_permanently_delete_invoice_' . $trash_id)) {
        $list_error = new WP_Error('invalid_nonce', 'درخواست حذف دائمی معتبر نیست؛ صفحه را تازه‌سازی کنید.');
    } else {
        $permanently_deleted = zigurat_invoice_delete_from_trash($trash_id);
        if (is_wp_error($permanently_deleted)) {
            $list_error = $permanently_deleted;
        } else {
            wp_safe_redirect(add_query_arg('invoice-status', 'permanently-deleted', zigurat_invoice_page_url(array('brand'=>$permanently_deleted->brand, 'view'=>'trash'))));
            exit;
        }
    }
    $view = 'trash';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_invoice_settings'])) {
    $nonce = isset($_POST['invoice_settings_nonce']) ? sanitize_text_field(wp_unslash($_POST['invoice_settings_nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'zigurat_save_invoice_settings')) {
        $settings_error = new WP_Error('invalid_nonce', 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.');
    } else {
        $settings_saved = zigurat_invoice_save_initial_settings($_POST);
        if (is_wp_error($settings_saved)) {
            $settings_error = $settings_saved;
        } else {
            wp_safe_redirect(zigurat_invoice_page_url(array('view'=>'settings','settings-status'=>'saved')) . '#invoice-settings-save-result');
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_invoice'])) {
    $nonce = isset($_POST['invoice_nonce']) ? sanitize_text_field(wp_unslash($_POST['invoice_nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'zigurat_save_invoice')) {
        $form_error = new WP_Error('invalid_nonce', 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.');
    } else {
        $saved = zigurat_invoice_save($_POST);
        if (is_wp_error($saved)) {
            $form_error = $saved;
        } else {
            $saved_view = zigurat_invoice_is_locked($saved) ? 'list' : 'form';
            $saved_args = array('brand'=>$saved->brand,'view'=>$saved_view,'invoice-status'=>zigurat_invoice_is_locked($saved) ? 'saved-locked' : 'saved');
            // Notify already-open project and invoice-list tabs about every saved
            // document. This also covers newly-created proformas and payment changes.
            $saved_args['workflow_event'] = 'invoice-saved';
            $saved_args['workflow_invoice_id'] = (int) $saved->id;
            $saved_args['workflow_source_proforma_id'] = absint($saved->source_proforma_id ?? 0);
            $saved_args['workflow_payment_status'] = sanitize_key((string) ($saved->payment_status ?? ''));
            $saved_args['workflow_document_type'] = sanitize_key((string) $saved->document_type);
            $saved_args['workflow_invoice_url'] = $saved->document_type === 'invoice'
                ? zigurat_invoice_page_url(array('brand'=>$saved->brand,'view'=>'form','type'=>'invoice','edit'=>$saved->id))
                : '';
            if ($saved_view === 'form') {
                $saved_args['type'] = $saved->document_type;
                $saved_args['edit'] = $saved->id;
            }
            wp_safe_redirect(zigurat_invoice_page_url($saved_args) . '#invoice-save-result');
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_invoice_tax_status'])) {
    $tax_invoice_id = absint($_POST['invoice_id'] ?? 0);
    $nonce = isset($_POST['invoice_tax_quick_nonce']) ? sanitize_text_field(wp_unslash($_POST['invoice_tax_quick_nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'zigurat_invoice_tax_quick_' . $tax_invoice_id)) {
        $list_error = new WP_Error('invalid_nonce', 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.');
    } elseif (empty($_POST['confirm_tax_submission'])) {
        $list_error = new WP_Error('confirmation_required', 'برای تغییر وضعیت مؤدیان، تأیید نهایی لازم است.');
    } else {
        $tax_saved = zigurat_invoice_set_tax_status($tax_invoice_id, $_POST['tax_status_target'] ?? '', $_POST['tax_submission_quarter'] ?? 0);
        if (is_wp_error($tax_saved)) {
            $list_error = $tax_saved;
        } else {
            $return_url = $invoice_status_return_url(zigurat_invoice_page_url(array('brand'=>'official','view'=>'list')));
            $return_url = preg_replace('/#.*$/', '', add_query_arg('invoice-status', 'tax-updated', $return_url));
            wp_safe_redirect($return_url . '#invoice-row-' . $tax_invoice_id);
            exit;
        }
    }
    $invoice_for_list = zigurat_invoice_get($tax_invoice_id);
    $brand = $invoice_for_list ? $invoice_for_list->brand : 'official';
    $view = 'list';
}

if ($view === 'export') {
    $export_nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
    if (!wp_verify_nonce($export_nonce, 'zigurat_invoice_export')) {
        wp_die('درخواست خروجی معتبر نیست.', 'خطا', array('response'=>403));
    }
    zigurat_invoice_download_xlsx(array(
        'brand' => $brand,
        'sort' => $invoice_list_sort_selection,
        'type' => isset($_GET['filter_type']) ? sanitize_key(wp_unslash($_GET['filter_type'])) : '',
        'status' => isset($_GET['filter_status']) ? sanitize_key(wp_unslash($_GET['filter_status'])) : '',
        'customer_names' => zigurat_invoice_sanitize_customer_names(isset($_GET['filter_buyers']) ? wp_unslash($_GET['filter_buyers']) : array()),
        'payment_status' => isset($_GET['filter_payment_status']) ? sanitize_key(wp_unslash($_GET['filter_payment_status'])) : '',
        'tax_status' => isset($_GET['filter_tax_status']) ? sanitize_key(wp_unslash($_GET['filter_tax_status'])) : '',
        'submission_quarter' => $brand === 'official' ? zigurat_invoice_submission_quarter($_GET['filter_tax_submission_quarter'] ?? 0) : 0,
        'search' => isset($_GET['invoice_search']) ? sanitize_text_field(wp_unslash($_GET['invoice_search'])) : '',
        'tax_year' => isset($_GET['tax_year']) ? absint($_GET['tax_year']) : 0,
        'tax_quarter' => isset($_GET['tax_quarter']) ? absint($_GET['tax_quarter']) : 0,
    ));
}

if ($view === 'print' || $view === 'trash_print') {
    nocache_headers();
    $print_invoice_id = isset($_GET['invoice_id']) ? absint($_GET['invoice_id']) : (isset($_GET['id']) ? absint($_GET['id']) : 0);
    $print_is_trash = $view === 'trash_print';
    if ($print_is_trash && !current_user_can('manage_options')) {
        wp_die('اجازه مشاهده سطل زباله را ندارید.', 'خطا', array('response'=>403));
    }
    $invoice = $print_is_trash ? zigurat_invoice_trash_get_invoice($print_invoice_id) : zigurat_invoice_get($print_invoice_id);
    if (!$invoice) {
        wp_die('فاکتور پیدا نشد.', 'خطا', array('response'=>404));
    }
    $print_subject = trim((string) ($invoice->project_name ?? ''));
    $print_subject = preg_replace('/[\\\\\/:*?"<>|]+/u', '-', $print_subject);
    $print_number = str_replace('/', '-', zigurat_invoice_object_number($invoice));
    $print_title = $print_number . ($print_subject !== '' ? '. ' . $print_subject : '');
    remove_action('wp_head', '_wp_render_title_tag', 1);
    ?><!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo esc_html($print_title); ?></title><?php wp_head(); ?>
    </head><body class="invoice-print-body" data-print-filename="<?php echo esc_attr($print_title); ?>">
        <div class="invoice-print-toolbar no-print">
            <?php if (!$print_is_trash): ?>

                <section class="invoice-pdf-controls" aria-label="تنظیم و ساخت PDF">
                    <fieldset class="invoice-pdf-choices"><legend>جهت صفحه</legend><label><input type="radio" name="pdf_orientation" value="landscape" checked>افقی</label><label><input type="radio" name="pdf_orientation" value="portrait">عمودی</label></fieldset>
                    <div class="invoice-pdf-actions"><button type="button" data-pdf-generate>ساخت PDF</button><button type="button" data-pdf-print hidden>چاپ / دریافت PDF</button></div>
                    <output class="invoice-pdf-status" aria-live="polite"></output>
                </section>
            <?php else: ?><button type="button" onclick="window.print()">چاپ / ذخیره PDF</button><?php endif; ?>
        </div>
        <?php if (!$print_is_trash): ?><section class="invoice-pdf-preview no-print" data-pdf-preview hidden aria-label="پیش‌نمایش PDF"><div class="invoice-pdf-preview__heading"><h2>پیش‌نمایش PDF</h2><div class="invoice-pdf-preview__pager"><button type="button" data-pdf-prev disabled>صفحه قبل</button><span data-pdf-page aria-live="polite"></span><button type="button" data-pdf-next disabled>صفحه بعد</button></div></div><div class="invoice-pdf-preview__canvas-wrap"><canvas data-pdf-canvas aria-label="صفحهٔ PDF"></canvas></div></section><?php endif; ?>
        <main class="invoice-print-sheet"><?php get_template_part('template-parts/invoice-document', null, array('invoice'=>$invoice)); ?></main><?php wp_footer(); ?></body></html><?php
    exit;
}

$editing_invoice = $edit_id ? zigurat_invoice_get($edit_id) : null;
$is_readonly_invoice = false;
$source_proforma = null;
$branch_source = null;
$correction_source = null;
$copy_source = null;
if ($editing_invoice) {
    $brand = $editing_invoice->brand;
    $document_type = $editing_invoice->document_type;
    if ($view === 'form' && zigurat_invoice_is_locked($editing_invoice) && !zigurat_invoice_admin_edit_allowed($editing_invoice->id)) {
        $is_readonly_invoice = true;
    }
} elseif ($from_proforma_id) {
    $candidate_proforma = zigurat_invoice_get($from_proforma_id);
    if ($candidate_proforma && $candidate_proforma->document_type === 'proforma') {
        $previous_conversion = zigurat_invoice_get_conversion($from_proforma_id);
        if ($previous_conversion && $_SERVER['REQUEST_METHOD'] !== 'POST') {
            wp_safe_redirect(zigurat_invoice_page_url(array(
                'brand' => $previous_conversion->brand,
                'view' => 'form',
                'type' => 'invoice',
                'edit' => $previous_conversion->id,
                'invoice-status' => 'already-converted',
            )));
            exit;
        }
        $source_proforma = $candidate_proforma;
        $brand = $source_proforma->brand;
        $document_type = 'invoice';
        $view = 'form';
    } elseif (!$form_error) {
        $form_error = new WP_Error('invalid_source_proforma', 'پیش‌فاکتور انتخاب‌شده معتبر نیست.');
    }
} elseif ($branch_from_id) {
    $candidate_branch = zigurat_invoice_get($branch_from_id);
    $branch_root = $candidate_branch && !empty($candidate_branch->parent_invoice_id)
        ? zigurat_invoice_get($candidate_branch->parent_invoice_id)
        : $candidate_branch;
    if ($candidate_branch && $branch_root && !empty($branch_root->allow_branches)) {
        $branch_source = $candidate_branch;
        $brand = $candidate_branch->brand;
        $document_type = $candidate_branch->document_type;
        $view = 'form';
    } elseif (!$form_error) {
        $form_error = new WP_Error('invalid_branch', 'امکان ایجاد انشعاب برای این سند فعال نیست.');
    }
} elseif ($correction_from_id) {
    $candidate_correction = zigurat_invoice_get($correction_from_id);
    if ($candidate_correction && $candidate_correction->brand === 'official' && $candidate_correction->document_type === 'invoice') {
        $correction_source = $candidate_correction;
        $brand = 'official';
        $document_type = 'invoice';
        $view = 'form';
    } elseif (!$form_error) {
        $form_error = new WP_Error('invalid_reference', 'فاکتور مرجع اصلاحیه معتبر نیست.');
    }
} elseif ($copy_from_id) {
    $candidate_copy = zigurat_invoice_get($copy_from_id);
    if ($candidate_copy && empty($candidate_copy->parent_invoice_id)) {
        $copy_source = $candidate_copy;
        $brand = in_array($brand, array('official', 'unofficial'), true) ? $brand : $copy_source->brand;
        $document_type = $copy_source->document_type;
        $view = 'form';
    } elseif (!$form_error) {
        $form_error = new WP_Error('invalid_copy_source', 'سند مبدأ برای کپی معتبر نیست.');
    }
}
$copy_origin = $editing_invoice && !empty($editing_invoice->copied_from_invoice_id)
    ? zigurat_invoice_get($editing_invoice->copied_from_invoice_id)
    : null;
if (!in_array($brand, array('official','unofficial'), true)) { $brand = ''; }
if (!in_array($document_type, array('proforma','invoice'), true)) { $document_type = 'proforma'; }
if ($view === 'manage') { $view = 'list'; }
if ($brand && $view === '') { $view = 'list'; }

if ($view === 'form') {
    $tab_document = $editing_invoice ?: ($source_proforma ?: ($branch_source ?: ($correction_source ?: $copy_source)));
    $tab_title = $tab_document ? trim((string) ($tab_document->subject ?? '')) : '';
    if ($tab_title === '' && $tab_document) {
        $tab_title = trim((string) ($tab_document->project_name ?? ''));
    }
    if ($tab_title === '') {
        $tab_title = zigurat_invoice_document_label($document_type);
        if ($tab_document) {
            $tab_title .= ' ' . zigurat_invoice_object_number($tab_document);
        }
    }
    add_filter('pre_get_document_title', static function () use ($tab_title) {
        return wp_strip_all_tags($tab_title);
    }, 999);
}

get_header();
?>
<?php if (isset($_GET['workflow_event'], $_GET['workflow_invoice_id'])
    && sanitize_key(wp_unslash($_GET['workflow_event'])) === 'invoice-saved'
    && ($workflow_invoice_id = absint($_GET['workflow_invoice_id'])) > 0): ?>
<script>
(function () {
  try {
    window.localStorage.setItem('zigurat_workflow_event', JSON.stringify({
      type: 'invoice-saved',
      invoiceId: <?php echo (int) $workflow_invoice_id; ?>,
      sourceProformaId: <?php echo absint($_GET['workflow_source_proforma_id'] ?? 0); ?>,
      paymentStatus: <?php echo wp_json_encode(sanitize_key(wp_unslash($_GET['workflow_payment_status'] ?? ''))); ?>,
      documentType: <?php echo wp_json_encode(sanitize_key(wp_unslash($_GET['workflow_document_type'] ?? ''))); ?>,
      invoiceUrl: <?php echo wp_json_encode(esc_url_raw(wp_unslash($_GET['workflow_invoice_url'] ?? ''))); ?>,
      at: Date.now()
    }));
  } catch (error) {}
}());
</script>
<?php endif; ?>
<main class="invoice-admin-page <?php echo $brand === 'unofficial' ? 'invoice-admin-page--unofficial' : ''; ?>"><div class="container">
    <div class="invoice-admin-top no-print"><a href="<?php echo esc_url(zigurat_manager_login_url()); ?>">بازگشت به پنل مدیران</a><?php if ($brand || $view === 'settings'): ?><a href="<?php echo esc_url(zigurat_invoice_page_url()); ?>">انتخاب نوع فاکتور</a><?php endif; ?><?php if (current_user_can('manage_options')): ?><a class="<?php echo $view === 'settings' ? 'is-active' : ''; ?>" href="<?php echo esc_url(zigurat_invoice_page_url(array('view'=>'settings'))); ?>">تنظیمات اولیه فاکتورها</a><?php endif; ?></div>

    <?php if ($view === 'settings' && current_user_can('manage_options')): ?>
        <?php
        $seller_labels = array('name'=>'نام فروشنده','national_id'=>'شماره ملی/ثبت','economic_no'=>'شماره اقتصادی','province'=>'استان','city'=>'شهر','postal_code'=>'کدپستی','phone'=>'تلفن');
        $brand_settings = array('official'=>zigurat_invoice_get_brand_settings('official'),'unofficial'=>zigurat_invoice_get_brand_settings('unofficial'));
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            foreach (array('official','unofficial') as $settings_brand) {
                foreach (array_keys($brand_settings[$settings_brand]['seller']) as $settings_key) {
                    if (isset($_POST['setting_'.$settings_brand.'_'.$settings_key])) $brand_settings[$settings_brand]['seller'][$settings_key]=wp_unslash($_POST['setting_'.$settings_brand.'_'.$settings_key]);
                }
                if (isset($_POST['setting_'.$settings_brand.'_payment_info'])) $brand_settings[$settings_brand]['payment_info']=wp_unslash($_POST['setting_'.$settings_brand.'_payment_info']);
                if (isset($_POST['setting_'.$settings_brand.'_notes'])) $brand_settings[$settings_brand]['notes']=wp_unslash($_POST['setting_'.$settings_brand.'_notes']);
                if (isset($_POST['setting_'.$settings_brand.'_tax_rate'])) $brand_settings[$settings_brand]['tax_rate']=wp_unslash($_POST['setting_'.$settings_brand.'_tax_rate']);
                $brand_settings[$settings_brand]['bottom_borders'] = ($_POST['setting_'.$settings_brand.'_bottom_borders'] ?? '') === '1';
                foreach (array('stamp_size_mm','stamp_position','stamp_x_percent','stamp_bottom_mm') as $stamp_setting_key) {
                    if (isset($_POST['setting_'.$settings_brand.'_'.$stamp_setting_key])) $brand_settings[$settings_brand][$stamp_setting_key]=wp_unslash($_POST['setting_'.$settings_brand.'_'.$stamp_setting_key]);
                }
            }
        }
        ?>
        <section class="invoice-workspace invoice-settings-page">
            <div class="invoice-admin-heading"><span>تنظیمات مدیر کل</span><h1>تنظیمات اولیه فاکتورها</h1><p>مشخصات فروشنده به‌عنوان مقدار پیش‌فرض در سندهای جدید قرار می‌گیرد. اندازه و جای مهر، تنظیم چاپی هر مجموعه است و روی چاپ اسناد همان مجموعه اعمال می‌شود.</p></div>
            <form class="invoice-editor invoice-settings-form" method="post" action="#invoice-settings-save-result" enctype="multipart/form-data">
                <?php wp_nonce_field('zigurat_save_invoice_settings','invoice_settings_nonce'); ?><input type="hidden" name="save_invoice_settings" value="1">
                <div class="invoice-settings-grid">
                    <?php foreach (array('official'=>'زیگورات — فاکتور رسمی','unofficial'=>'فروشگاه دیاموند — فاکتور غیررسمی') as $settings_brand=>$settings_title): ?>
                        <?php
                        $stamp_editor_id = 'invoice-stamp-editor-' . $settings_brand;
                        $stamp_editor_url = !empty($brand_settings[$settings_brand]['stamp_id']) ? wp_get_attachment_image_url(absint($brand_settings[$settings_brand]['stamp_id']), 'full') : '';
                        $stamp_editor_size = zigurat_invoice_stamp_number($brand_settings[$settings_brand]['stamp_size_mm'] ?? '', 20, 70, $settings_brand === 'official' ? 46 : 40);
                        $stamp_editor_position = ($brand_settings[$settings_brand]['stamp_position'] ?? 'right') === 'left' ? 'left' : 'right';
                        $stamp_editor_x = zigurat_invoice_stamp_number($brand_settings[$settings_brand]['stamp_x_percent'] ?? '', 10, 90, $stamp_editor_position === 'right' ? 75 : 25);
                        $stamp_editor_bottom = zigurat_invoice_stamp_number($brand_settings[$settings_brand]['stamp_bottom_mm'] ?? '', 0, 30, 0);
                        ?>
                        <fieldset><legend><?php echo esc_html($settings_title); ?></legend><div class="invoice-fields invoice-fields--2">
                            <?php foreach ($seller_labels as $settings_key=>$settings_label): ?><label><?php echo esc_html($settings_label); ?><input name="setting_<?php echo esc_attr($settings_brand.'_'.$settings_key); ?>" value="<?php echo esc_attr($brand_settings[$settings_brand]['seller'][$settings_key]??''); ?>" <?php echo $settings_key==='name'?'required':''; ?>></label><?php endforeach; ?>
                            <label class="is-full">نشانی<textarea name="setting_<?php echo esc_attr($settings_brand); ?>_address" rows="3"><?php echo esc_textarea($brand_settings[$settings_brand]['seller']['address']??''); ?></textarea></label>
                            <label class="is-full">توضیحات پیش‌فرض فاکتور<textarea name="setting_<?php echo esc_attr($settings_brand); ?>_notes" rows="4"><?php echo esc_textarea($brand_settings[$settings_brand]['notes'] ?? ''); ?></textarea></label>
                            <label class="is-full">اطلاعات پرداخت پیش‌فرض<textarea name="setting_<?php echo esc_attr($settings_brand); ?>_payment_info" rows="5"><?php echo esc_textarea($brand_settings[$settings_brand]['payment_info']); ?></textarea></label>
                            <?php get_template_part('template-parts/invoice-border-toggle', null, array('brand'=>$settings_brand, 'enabled'=>!empty($brand_settings[$settings_brand]['bottom_borders']))); ?>
                            <div class="invoice-stamp-setting is-full">
                                <label>تصویر مهر فروشنده (PNG شفاف پیشنهاد می‌شود)<input type="file" name="setting_<?php echo esc_attr($settings_brand); ?>_stamp_file" accept="image/png,image/jpeg,image/webp"></label>
                                <input type="hidden" name="setting_<?php echo esc_attr($settings_brand); ?>_stamp_id" value="<?php echo absint($brand_settings[$settings_brand]['stamp_id'] ?? 0); ?>">
                                <?php if (!empty($brand_settings[$settings_brand]['stamp_id'])): ?>
                                    <div class="invoice-stamp-preview"><?php echo wp_get_attachment_image(absint($brand_settings[$settings_brand]['stamp_id']), 'thumbnail'); ?><label><input type="checkbox" name="setting_<?php echo esc_attr($settings_brand); ?>_remove_stamp" value="1"> حذف مهر فعلی</label></div>
                                <?php endif; ?>
                            </div>
                            <div class="invoice-stamp-layout-settings is-full">
                                <div class="invoice-stamp-layout-settings__heading"><strong>اندازه و جای مهر در چاپ</strong><small>در ویرایشگر دیداری، مهر را بکشید و از دستگیره گوشه آن برای تغییر اندازه استفاده کنید.</small></div>
                                <div class="invoice-stamp-layout-fields">
                                    <input type="hidden" name="setting_<?php echo esc_attr($settings_brand); ?>_stamp_size_mm" value="<?php echo esc_attr($stamp_editor_size); ?>">
                                    <input type="hidden" name="setting_<?php echo esc_attr($settings_brand); ?>_stamp_bottom_mm" value="<?php echo esc_attr($stamp_editor_bottom); ?>">
                                    <input type="hidden" name="setting_<?php echo esc_attr($settings_brand); ?>_stamp_x_percent" value="<?php echo esc_attr($stamp_editor_x); ?>">
                                    <input type="hidden" name="setting_<?php echo esc_attr($settings_brand); ?>_stamp_position" value="<?php echo esc_attr($stamp_editor_position); ?>">
                                    <button class="invoice-stamp-editor-open" type="button" data-stamp-editor-open="<?php echo esc_attr($stamp_editor_id); ?>"><span>تنظیم دیداری مهر</span><small>باز کردن نمونه فاکتور خالی</small></button>
                                </div>
                                <dialog class="invoice-stamp-editor-dialog" id="<?php echo esc_attr($stamp_editor_id); ?>" data-stamp-editor data-brand="<?php echo esc_attr($settings_brand); ?>">
                                    <div class="invoice-stamp-editor-dialog__header"><div><strong>تنظیم دیداری مهر <?php echo esc_html($settings_brand === 'official' ? 'زیگورات' : 'دیاموند'); ?></strong><small>مهر را جابه‌جا کنید یا دستگیره طلایی را بکشید؛ دکمه تأیید، جای مهر را همان لحظه ذخیره می‌کند.</small></div><span class="invoice-stamp-editor-paper-badge">A4 افقی</span><button type="button" data-stamp-editor-close aria-label="بستن">×</button></div>
                                    <div class="invoice-stamp-editor-viewport">
                                        <article class="invoice-document invoice-stamp-editor-document invoice-document--<?php echo esc_attr($settings_brand); ?><?php echo !empty($brand_settings[$settings_brand]['bottom_borders']) ? ' has-bottom-borders' : ''; ?>" dir="rtl">
                                            <header class="invoice-document__header"><div class="invoice-brand"><strong><?php echo esc_html($settings_brand === 'official' ? 'زیگورات' : 'فروشگاه دیاموند'); ?></strong></div><h1>پیش‌نمایش فاکتور</h1><div><b>شماره: ۰۰۰</b></div></header>
                                            <section class="invoice-party"><h2>مشخصات فروشنده</h2><div class="invoice-stamp-editor-lines"><span></span><span></span><span></span></div></section>
                                            <section class="invoice-party"><h2>مشخصات خریدار</h2><div class="invoice-stamp-editor-lines"><span></span><span></span><span></span></div></section>
                                            <div class="invoice-stamp-editor-blank-table"><div></div><div></div><div></div></div>
                                            <div class="invoice-bottom"><div class="invoice-notes"><p>توضیحات</p></div><dl class="invoice-totals"><div><dt>جمع کل</dt><dd>۰ ریال</dd></div><div><dt>مانده</dt><dd>۰ ریال</dd></div></dl></div>
                                            <footer class="invoice-signatures"><div class="invoice-signature invoice-signature--seller invoice-signature--stamp-<?php echo esc_attr($stamp_editor_position); ?>" data-stamp-stage><span>مهر و امضای فروشنده</span><div class="invoice-stamp-editor-object" data-stamp-object tabindex="0" role="application" aria-label="مهر قابل جابه‌جایی" style="--stamp-editor-size:<?php echo esc_attr($stamp_editor_size); ?>mm;--stamp-editor-x:<?php echo esc_attr($stamp_editor_x); ?>%;--stamp-editor-bottom:<?php echo esc_attr($stamp_editor_bottom); ?>mm;"><?php if ($stamp_editor_url): ?><img src="<?php echo esc_url($stamp_editor_url); ?>" alt="مهر فروشنده" draggable="false"><?php else: ?><span class="invoice-stamp-editor-placeholder">نمونه مهر</span><?php endif; ?><button type="button" class="invoice-stamp-editor-resize" data-stamp-resize aria-label="تغییر اندازه مهر"></button></div></div><div class="invoice-signature"><span>مهر و امضای خریدار</span></div></footer>
                                        </article>
                                    </div>
                                    <div class="invoice-stamp-editor-dialog__footer"><div><span>اندازه: <b data-stamp-size-output><?php echo esc_html($stamp_editor_size); ?></b> میلی‌متر</span><span>فاصله از پایین: <b data-stamp-bottom-output><?php echo esc_html($stamp_editor_bottom); ?></b> میلی‌متر</span><span class="invoice-stamp-save-status" data-stamp-save-status role="status" hidden></span></div><div><button type="button" data-stamp-reset>بازنشانی جای پیشنهادی</button><button type="button" data-stamp-editor-accept>تأیید و ذخیره جای مهر</button></div></div>
                                </dialog>
                            </div>
                            <label>مالیات پیش‌فرض (%)<input type="number" min="0" max="100" step="0.01" name="setting_<?php echo esc_attr($settings_brand); ?>_tax_rate" value="<?php echo esc_attr($brand_settings[$settings_brand]['tax_rate']); ?>"></label>
                        </div></fieldset>
                    <?php endforeach; ?>
                </div>
                <fieldset><legend>شماره بعدی اسناد</legend><p class="invoice-settings-help">عددی را وارد کنید که سند بعدی با آن ثبت شود. شماره باید در فهرست اسناد فعال خالی باشد؛ شماره فاکتورهای موجود قابل تکرار نیست.</p><div class="invoice-fields invoice-fields--4">
                    <?php foreach (array('official_proforma'=>'پیش‌فاکتور رسمی','official_invoice'=>'فاکتور رسمی','unofficial_proforma'=>'پیش‌فاکتور غیررسمی','unofficial_invoice'=>'فاکتور غیررسمی') as $number_key=>$number_label): [$number_brand,$number_type]=explode('_',$number_key,2); $number_value=zigurat_invoice_next_number($number_brand,$number_type); if(isset($_POST['next_'.$number_key]))$number_value=wp_unslash($_POST['next_'.$number_key]); ?><label><?php echo esc_html($number_label); ?><input type="number" min="1" step="1" name="next_<?php echo esc_attr($number_key); ?>" value="<?php echo esc_attr($number_value); ?>" required></label><?php endforeach; ?>
                </div></fieldset>
                <div class="invoice-editor-actions"><button type="submit">ذخیره تنظیمات اولیه</button></div>
                <?php if ($settings_error): ?><div class="invoice-notice invoice-save-result is-error" id="invoice-settings-save-result" role="alert"><?php echo esc_html($settings_error->get_error_message()); ?></div><?php elseif (!empty($_GET['settings-status']) && $_GET['settings-status']==='saved'): ?><div class="invoice-notice invoice-save-result is-success" id="invoice-settings-save-result" role="status">تنظیمات اولیه فاکتورها ذخیره شد.</div><?php else: ?><span id="invoice-settings-save-result" aria-hidden="true"></span><?php endif; ?>
            </form>
        </section>
    <?php elseif (!$brand): ?>
        <section class="invoice-brand-picker" aria-labelledby="invoice-section-title"><div class="invoice-admin-heading"><span>صدور آنلاین اسناد فروش</span><h1 id="invoice-section-title">بخش فاکتور</h1><p>نوع فاکتور را انتخاب کنید. شماره هر سند هنگام اولین ذخیره به‌صورت خودکار و غیرتکراری ثبت می‌شود.</p></div><div class="invoice-brand-cards"><a class="invoice-brand-card invoice-brand-card--official" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>'official','view'=>'list'))); ?>"><strong>فاکتور رسمی زیگورات</strong><small>با مشخصات ثبتی، مالیات ارزش افزوده و اطلاعات پرداخت</small></a><a class="invoice-brand-card invoice-brand-card--unofficial" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>'unofficial','view'=>'list'))); ?>"><strong>فاکتور غیررسمی دیاموند</strong><small>مناسب پیش‌فاکتور و فاکتورهای فروشگاهی</small></a></div></section>
    <?php else: ?>
        <section class="invoice-workspace">
            <div class="invoice-admin-heading"><span><?php echo esc_html($brand === 'official' ? 'زیگورات' : 'دیاموند'); ?></span><h1><?php echo esc_html(zigurat_invoice_brand_label($brand)); ?></h1></div>
            <nav class="invoice-tabs no-print <?php echo current_user_can('manage_options') ? 'invoice-tabs--admin' : ''; ?>"><a class="<?php echo $view==='form'&&$document_type==='proforma'?'is-active':''; ?>" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$brand,'view'=>'form','type'=>'proforma'))); ?>">ثبت پیش‌فاکتور</a><a class="<?php echo $view==='form'&&$document_type==='invoice'?'is-active':''; ?>" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$brand,'view'=>'form','type'=>'invoice'))); ?>">ثبت فاکتور</a><a class="<?php echo $view==='list'?'is-active':''; ?>" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$brand,'view'=>'list'))); ?>">نمایش لیست فاکتورها</a><?php if (current_user_can('manage_options')): ?><a class="<?php echo $view==='trash'?'is-active':''; ?>" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$brand,'view'=>'trash'))); ?>">سطل زباله</a><?php endif; ?></nav>

            <?php if ($view === 'form'): ?>
                <?php
                $form_source = $editing_invoice ?: ($source_proforma ?: ($branch_source ?: ($correction_source ?: $copy_source)));
                $cross_brand_copy = $copy_source && $copy_source->brand !== $brand;
                $seller = $form_source && !$cross_brand_copy ? (array)$form_source->seller : zigurat_invoice_default_seller($brand);
                $current_brand_settings = zigurat_invoice_get_brand_settings($brand);
                $seller_stamp_id = absint($seller['stamp_id'] ?? ($current_brand_settings['stamp_id'] ?? 0));
                $include_stamp = $_SERVER['REQUEST_METHOD']==='POST' ? !empty($_POST['include_stamp']) : ($form_source && !empty($seller['include_stamp']));
                $field = static function ($key, $default='') use ($editing_invoice, $source_proforma, $branch_source, $correction_source, $copy_source, $cross_brand_copy) {
                    if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST[$key])) return wp_unslash($_POST[$key]);
                    if ($editing_invoice && isset($editing_invoice->$key)) return $editing_invoice->$key;
                    if ($branch_source && $key !== 'paid_amount' && isset($branch_source->$key)) return $branch_source->$key;
                    if ($source_proforma && !in_array($key, array('issue_date','status'), true) && isset($source_proforma->$key)) return $source_proforma->$key;
                    if ($correction_source && !in_array($key, array('issue_date','status','paid_amount'), true) && isset($correction_source->$key)) return $correction_source->$key;
                    if ($cross_brand_copy && in_array($key, array('payment_info', 'tax_rate', 'insurance_rate'), true)) return $default;
                    if ($copy_source && !in_array($key, array('issue_date','status','paid_amount'), true) && isset($copy_source->$key)) return $copy_source->$key;
                    return $default;
                };
                $default_tax_rate = ($brand === 'official' && $document_type === 'proforma')
                    ? 0
                    : zigurat_invoice_default_tax_rate($brand);
                if ($_SERVER['REQUEST_METHOD']==='POST') {
                    foreach ($seller as $seller_key=>$seller_value) if (isset($_POST['seller_'.$seller_key])) $seller[$seller_key]=wp_unslash($_POST['seller_'.$seller_key]);
                }
                if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['item_description']) && is_array($_POST['item_description'])) {
                    $form_items=array(); foreach($_POST['item_description'] as $i=>$description) $form_items[]=(object)array('description'=>wp_unslash($description),'quantity'=>wp_unslash($_POST['item_quantity'][$i]??1),'unit'=>wp_unslash($_POST['item_unit'][$i]??''),'unit_price'=>wp_unslash($_POST['item_unit_price'][$i]??0),'discount'=>wp_unslash($_POST['item_discount'][$i]??0));
                } else { $form_items=$form_source?$form_source->items:array((object)array('description'=>'','quantity'=>1,'unit'=>'عدد','unit_price'=>0,'discount'=>0)); }
                ?>
                <?php if ($is_readonly_invoice): ?><div class="invoice-notice is-success">این فاکتور تسویه شده و فقط برای مشاهده باز شده است؛ اطلاعات آن قابل ویرایش نیست.</div><?php elseif ($correction_source): ?><div class="invoice-notice is-warning">در حال ساخت اصلاحیه برای فاکتور شماره <bdi class="invoice-number" dir="ltr"><?php echo esc_html(zigurat_invoice_object_number($correction_source)); ?></bdi> هستید. اطلاعات سند کپی شده؛ موارد اصلاحی را بررسی و سپس سند جدید را ذخیره کنید.</div><?php elseif ($branch_source): ?><div class="invoice-notice is-branch">در حال ساخت فرعی بعدی از سند شماره <bdi class="invoice-number" dir="ltr"><?php echo esc_html(zigurat_invoice_object_number($branch_source)); ?></bdi> هستید. اقلام و مشخصات سند کپی شده‌اند؛ شماره و مبلغ پرداخت‌شده برای انشعاب جدید هستند.</div><?php elseif ($source_proforma): ?><div class="invoice-notice is-success">اطلاعات پیش‌فاکتور شماره <bdi class="invoice-number" dir="ltr"><?php echo esc_html(zigurat_invoice_object_number($source_proforma)); ?></bdi> منتقل شد. تاریخ و اطلاعات را بررسی کنید؛ شماره فاکتور فقط پس از کلیک روی ذخیره ساخته می‌شود.</div><?php elseif ($copy_source): ?><div class="invoice-notice is-copy">در حال ساخت کپی از سند شماره <bdi class="invoice-number" dir="ltr"><?php echo esc_html(zigurat_invoice_object_number($copy_source)); ?></bdi> هستید. اقلام و مشخصات منتقل شده، اما شماره، تاریخ و وضعیت پرداخت سند جدید هستند.</div><?php elseif ($copy_origin): ?><div class="invoice-notice is-copy">این سند از سند شماره <a href="<?php echo esc_url(zigurat_invoice_page_url(array('view'=>'print','id'=>$copy_origin->id))); ?>" target="_blank" rel="noopener"><bdi class="invoice-number" dir="ltr"><?php echo esc_html(zigurat_invoice_object_number($copy_origin)); ?></bdi></a> کپی شده است.</div><?php elseif (!empty($_GET['invoice-status']) && $_GET['invoice-status']==='already-converted'): ?><div class="invoice-notice is-success">این فاکتور قبلاً از پیش‌فاکتور انتخاب‌شده ساخته شده است.</div><?php endif; ?>
                <?php $can_manage_invoice_accounting = current_user_can('manage_options'); ?>
                <form class="invoice-editor <?php echo $is_readonly_invoice ? 'invoice-editor--readonly' : ''; ?>" method="post" action="#invoice-save-result" autocomplete="off" data-invoice-editor data-invoice-readonly="<?php echo $is_readonly_invoice ? '1' : '0'; ?>" data-invoice-unsaved="<?php echo $form_error ? '1' : '0'; ?>">
                    <?php wp_nonce_field('zigurat_save_invoice','invoice_nonce'); ?><?php if ($editing_invoice && zigurat_invoice_admin_edit_allowed($editing_invoice->id)): ?><input type="hidden" name="invoice_admin_edit_nonce" value="<?php echo esc_attr(wp_create_nonce('zigurat_admin_edit_' . $editing_invoice->id)); ?>"><?php endif; ?><input type="hidden" name="save_invoice" value="1"><input type="hidden" name="invoice_id" value="<?php echo $editing_invoice?(int)$editing_invoice->id:0; ?>"><input type="hidden" name="invoice_form_brand" value="<?php echo esc_attr($brand); ?>"><input type="hidden" name="invoice_form_document_type" value="<?php echo esc_attr($document_type); ?>"><?php if ($source_proforma): ?><input type="hidden" name="source_proforma_id" value="<?php echo (int) $source_proforma->id; ?>"><?php endif; ?><?php if ($branch_source): ?><input type="hidden" name="branch_source_id" value="<?php echo (int) $branch_source->id; ?>"><?php endif; ?><?php if ($correction_source): ?><input type="hidden" name="reference_invoice_id" value="<?php echo (int) $correction_source->id; ?>"><input type="hidden" name="tax_subject" value="correction"><?php endif; ?><?php if ($copy_source): ?><input type="hidden" name="copied_from_invoice_id" value="<?php echo (int) $copy_source->id; ?>"><?php endif; ?>
                    <?php if ($editing_invoice && $document_type === 'invoice'): ?>
                        <input type="hidden" name="accounting_revision" value="<?php echo esc_attr($field('accounting_revision', zigurat_invoice_accounting_revision($editing_invoice))); ?>">
                    <?php endif; ?>
                    <?php $header_number = $editing_invoice ? zigurat_invoice_object_number($editing_invoice) : ($branch_source ? zigurat_invoice_format_number($branch_source->document_number, zigurat_invoice_next_branch_suffix($branch_source)) : 'خودکار پس از ذخیره'); ?>
                    <div class="invoice-editor__title"><div><span><?php echo $is_readonly_invoice?'مشاهده سند':($editing_invoice?'اصلاح سند':($correction_source?'اصلاحیه جدید':($branch_source?'انشعاب جدید':($source_proforma?'تبدیل پیش‌فاکتور به فاکتور':($copy_source?'کپی سند':'سند جدید'))))); ?></span><h2><?php echo esc_html(zigurat_invoice_document_label($document_type)); ?></h2></div><strong data-invoice-number data-base-number="<?php echo esc_attr($editing_invoice && empty($editing_invoice->parent_invoice_id) ? zigurat_invoice_format_number($editing_invoice->document_number) : ''); ?>">شماره: <span data-invoice-number-value class="<?php echo ($editing_invoice || $branch_source) ? 'invoice-number' : ''; ?>" <?php echo ($editing_invoice || $branch_source) ? 'dir="ltr"' : ''; ?>><?php echo esc_html($header_number); ?></span></strong></div>
                    <?php $branch_checked = $_SERVER['REQUEST_METHOD']==='POST' ? !empty($_POST['allow_branches']) : ($editing_invoice ? !empty($editing_invoice->allow_branches) : ($branch_source ? true : ($source_proforma && !empty($source_proforma->allow_branches)))); ?>
                    <fieldset><legend>اطلاعات سند</legend><div class="invoice-fields invoice-fields--4"><label>تاریخ شمسی *<input name="issue_date" value="<?php echo esc_attr($field('issue_date',zigurat_invoice_today_jalali())); ?>" pattern="[0-9۰-۹]{4}/[0-9۰-۹]{2}/[0-9۰-۹]{2}" required autocomplete="off"></label><label>وضعیت<select name="status"><option value="issued" <?php selected($field('status','issued'),'issued'); ?>>صادرشده</option><option value="draft" <?php selected($field('status','issued'),'draft'); ?>>پیش‌نویس</option></select></label><label class="is-wide">نام پروژه<input name="project_name" value="<?php echo esc_attr($field('project_name')); ?>" placeholder="برای نمایش در فهرست و نام فایل"></label></div><?php if (!$correction_source && !$branch_source && (!$editing_invoice || empty($editing_invoice->parent_invoice_id))): ?><?php $branch_example_number = $editing_invoice ? zigurat_invoice_format_number($editing_invoice->document_number) : '200'; ?><label class="invoice-branch-toggle"><input type="checkbox" name="allow_branches" value="1" <?php checked($branch_checked); ?>><span><strong>این سند شماره پسونددار دارد</strong><small>با فعال‌کردن این گزینه، شماره همین سند به‌شکل <?php echo esc_html($branch_example_number . '/1'); ?> ذخیره می‌شود و فرعی بعدی <?php echo esc_html($branch_example_number . '/2'); ?> خواهد بود.</small></span></label><?php elseif (!$correction_source): ?><div class="invoice-branch-status">این سند یک نسخه فرعی است و امکان ساخت فرعی بعدی را دارد.</div><?php endif; ?></fieldset>
                    <details class="invoice-seller-settings"><summary>مشخصات فروشنده (<?php echo esc_html($brand==='official'?'زیگورات':'دیاموند'); ?>)</summary><div class="invoice-fields invoice-fields--3"><?php foreach(array('name'=>'نام فروشنده','national_id'=>'شماره ملی/ثبت','economic_no'=>'شماره اقتصادی','province'=>'استان','city'=>'شهر','postal_code'=>'کدپستی','phone'=>'تلفن') as $key=>$label): ?><label><?php echo esc_html($label); ?><input name="seller_<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($seller[$key]??''); ?>"></label><?php endforeach; ?><label class="is-full">نشانی<textarea name="seller_address" rows="2"><?php echo esc_textarea($seller['address']??''); ?></textarea></label></div></details>
                    <fieldset><legend>مشخصات خریدار</legend><div class="invoice-fields invoice-fields--3"><label class="is-wide">نام شخص حقیقی/حقوقی *<input name="customer_name" value="<?php echo esc_attr($field('customer_name')); ?>" required></label><label>شماره ملی/ثبت<input name="customer_national_id" value="<?php echo esc_attr($field('customer_national_id')); ?>"></label><label>شماره اقتصادی<input name="customer_economic_no" value="<?php echo esc_attr($field('customer_economic_no')); ?>"></label><label>استان<input name="customer_province" value="<?php echo esc_attr($field('customer_province')); ?>"></label><label>شهر<input name="customer_city" value="<?php echo esc_attr($field('customer_city')); ?>"></label><label>کدپستی<input name="customer_postal_code" value="<?php echo esc_attr($field('customer_postal_code')); ?>"></label><label>تلفن<input name="customer_phone" value="<?php echo esc_attr($field('customer_phone')); ?>"></label><label>شماره قرارداد<input name="contract_number" value="<?php echo esc_attr($field('contract_number')); ?>" autocomplete="off"></label><label>تاریخ قرارداد<input name="contract_date" value="<?php echo esc_attr($field('contract_date')); ?>" pattern="[0-9۰-۹]{4}/[0-9۰-۹]{2}/[0-9۰-۹]{2}" placeholder="۱۴۰۵/۰۷/۱۳" autocomplete="off"></label><label class="is-full">نشانی<textarea name="customer_address" rows="2"><?php echo esc_textarea($field('customer_address')); ?></textarea></label></div></fieldset>
                    <fieldset><legend>ردیف‌های کالا و خدمات</legend><label class="invoice-items-subject">موضوع فاکتور<input name="subject" value="<?php echo esc_attr($field('subject')); ?>" placeholder="موضوعی که روی نسخه چاپی فاکتور می‌آید"></label><div class="invoice-items-wrap"><table class="invoice-items-editor"><thead><tr><th class="invoice-row-order-heading">ردیف</th><th>شرح *</th><th>مقدار *</th><th>واحد</th><th>مبلغ واحد</th><th>تخفیف ردیف</th><th>جمع</th><th></th></tr></thead><tbody data-invoice-items><?php foreach($form_items as $item): ?><?php $item_quantity_value = rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.'); ?><tr><td class="invoice-row-order"><button type="button" data-row-drag-handle aria-label="جابجایی ردیف"><span data-row-number></span><i aria-hidden="true"></i></button></td><td><textarea name="item_description[]" rows="2" required><?php echo esc_textarea($item->description); ?></textarea></td><td><input name="item_quantity[]" type="text" inputmode="decimal" value="<?php echo esc_attr($item_quantity_value); ?>" data-quantity required aria-label="مقدار"></td><td><input name="item_unit[]" value="<?php echo esc_attr($item->unit); ?>" data-clear-on-focus></td><td><input name="item_unit_price[]" type="text" inputmode="numeric" value="<?php echo esc_attr($item->unit_price); ?>" data-money data-clear-on-focus required></td><td><input name="item_discount[]" type="text" inputmode="numeric" value="<?php echo esc_attr($item->discount); ?>" data-money></td><td data-line-total>۰</td><td><button type="button" data-remove-item aria-label="حذف ردیف">×</button></td></tr><?php endforeach; ?></tbody></table></div><button class="invoice-add-row" type="button" data-add-item>افزودن ردیف</button></fieldset>
                    <div class="invoice-editor-bottom">
                        <fieldset><legend>توضیحات و پرداخت</legend><label>توضیحات<textarea name="notes" rows="5"><?php echo esc_textarea($field('notes',zigurat_invoice_default_notes($brand))); ?></textarea></label><label>اطلاعات پرداخت<textarea name="payment_info" rows="5"><?php echo esc_textarea($field('payment_info',zigurat_invoice_default_payment_info($brand))); ?></textarea></label><?php if ($seller_stamp_id): ?><input type="hidden" name="seller_stamp_id" value="<?php echo (int) $seller_stamp_id; ?>"><div class="invoice-branch-toggle invoice-stamp-toggle"><label class="invoice-branch-switch"><input type="checkbox" name="include_stamp" value="1" aria-label="درج مهر فروشنده در فاکتور چاپی" <?php checked($include_stamp); ?>></label><span><strong>درج مهر فروشنده در فاکتور چاپی</strong><small>با فعال‌کردن این گزینه، مهر تنظیم‌شده روی نسخه چاپی درج می‌شود.</small></span></div><?php endif; ?></fieldset>
                        <?php $shipping_mode_value = $field('shipping_mode','fixed') === 'percent' ? 'percent' : 'fixed'; $shipping_entry_value = isset($_POST['shipping_value']) ? wp_unslash($_POST['shipping_value']) : ($shipping_mode_value === 'percent' ? $field('shipping_rate',0) : $field('shipping',0)); $shipping_fixed_value = $shipping_mode_value === 'fixed' ? $shipping_entry_value : $field('shipping',0); $shipping_percent_value = $shipping_mode_value === 'percent' ? $shipping_entry_value : $field('shipping_rate',0); ?>
                        <fieldset><legend>محاسبات</legend><div class="invoice-fields"><div class="invoice-shipping-field"><input type="hidden" name="shipping_mode" value="<?php echo esc_attr($shipping_mode_value); ?>"><div class="invoice-shipping-field__title"><label class="invoice-branch-toggle invoice-branch-switch invoice-shipping-field__switch"><input type="checkbox" data-shipping-mode-toggle aria-label="محاسبه درصدی ایاب ذهاب" <?php checked($shipping_mode_value,'percent'); ?>></label><span data-shipping-label><?php echo $shipping_mode_value === 'percent' ? 'درصد ایاب ذهاب' : 'مبلغ ایاب ذهاب'; ?></span></div><input name="shipping_value" type="text" inputmode="<?php echo $shipping_mode_value === 'percent' ? 'decimal' : 'numeric'; ?>" value="<?php echo esc_attr($shipping_entry_value); ?>" data-fixed-value="<?php echo esc_attr($shipping_fixed_value); ?>" data-percent-value="<?php echo esc_attr($shipping_percent_value); ?>" aria-label="<?php echo esc_attr($shipping_mode_value === 'percent' ? 'درصد ایاب ذهاب' : 'مبلغ ایاب ذهاب'); ?>"></div><label>ضریب بالاسری/سود پیمانکار (%)<input name="overhead_rate" type="number" min="0" max="100" step="0.01" value="<?php echo esc_attr($field('overhead_rate',0)); ?>" data-clear-on-focus></label><label>تخفیف کلی<input name="discount" type="text" inputmode="numeric" value="<?php echo esc_attr($field('discount',0)); ?>" data-money></label><?php if ($brand === 'official'): ?><label>ضریب بیمه (%)<input name="insurance_rate" type="number" min="0" max="100" step="0.01" value="<?php echo esc_attr($field('insurance_rate',0)); ?>" data-clear-on-focus></label><?php endif; ?><label>مالیات ارزش افزوده (%)<input name="tax_rate" type="number" min="0" max="100" step="0.01" value="<?php echo esc_attr($field('tax_rate',$default_tax_rate)); ?>" data-clear-on-focus></label></div><dl class="invoice-live-totals"><div><dt>جمع اقلام</dt><dd data-subtotal>۰ ریال</dd></div><div><dt>ایاب ذهاب</dt><dd data-shipping>۰ ریال</dd></div><div><dt>بالاسری/سود پیمانکار</dt><dd data-overhead>۰ ریال</dd></div><div><dt>تخفیف کلی</dt><dd data-discount>۰ ریال</dd></div><?php if ($brand === 'official'): ?><div><dt>بیمه</dt><dd data-insurance>۰ ریال</dd></div><?php endif; ?><div><dt>مالیات ارزش افزوده</dt><dd data-tax>۰ ریال</dd></div><div class="is-grand-total"><dt>جمع کل</dt><dd data-grand-total>۰ ریال</dd></div><?php if ($document_type === 'invoice'): ?><div class="is-paid"><dt>مبلغ پرداخت‌شده</dt><dd><input name="paid_amount" type="text" inputmode="numeric" value="<?php echo esc_attr($field('paid_amount',0)); ?>" data-money <?php echo $can_manage_invoice_accounting ? '' : 'readonly'; ?>></dd></div><div class="is-balance"><dt>مانده</dt><dd data-balance>۰ ریال</dd></div><?php else: ?><div class="is-balance"><dt>مانده</dt><dd data-balance>۰ ریال</dd></div><?php endif; ?></dl></fieldset>
                        <?php if ($document_type === 'invoice'): ?><fieldset class="invoice-accounting-fields"><legend>تسویه و کسورات</legend><p class="invoice-field-hint">مانده در بخش محاسبات = جمع کل − مبلغ پرداخت‌شده. مانده خالص = مانده − کسورات؛ با صفرشدن مانده خالص، فاکتور تسویه‌شده محسوب می‌شود. مبلغ پرداخت‌شده و مانده در چاپ می‌آیند؛ کسورات و شرح آن چاپ نمی‌شوند.</p><div class="invoice-fields"><label>مبلغ کسورات<input name="deduction_amount" type="text" inputmode="numeric" value="<?php echo esc_attr($field('deduction_amount',0)); ?>" data-money <?php echo $can_manage_invoice_accounting ? '' : 'readonly'; ?>></label><label>شرح کسورات<input name="deduction_note" type="text" value="<?php echo esc_attr($field('deduction_note','')); ?>" <?php echo $can_manage_invoice_accounting ? '' : 'readonly'; ?>></label><div class="invoice-net-balance"><span>مانده خالص</span><strong data-net-balance>۰ ریال</strong></div></div></fieldset><?php else: ?><input type="hidden" name="deduction_amount" value="0"><input type="hidden" name="deduction_note" value=""><input type="hidden" name="paid_amount" value="0"><?php endif; ?>
                    </div>
                    <div class="invoice-editor-actions no-print"><?php if (!$is_readonly_invoice): ?><button type="submit">ذخیره <?php echo esc_html(zigurat_invoice_document_label($document_type)); ?></button><?php endif; ?><?php if($editing_invoice): ?><a data-invoice-print href="<?php echo esc_url(zigurat_invoice_page_url(array('view'=>'print','id'=>$editing_invoice->id))); ?>" target="_blank" rel="noopener">چاپ / ساخت PDF</a><?php get_template_part('template-parts/invoice-copy-menu', null, array('invoice' => $editing_invoice)); ?><?php if ($is_readonly_invoice && $editing_invoice && current_user_can('manage_options')): ?>
                        <a class="invoice-admin-edit" href="<?php echo esc_url(add_query_arg('invoice_admin_edit_nonce', wp_create_nonce('zigurat_admin_edit_' . $editing_invoice->id), zigurat_invoice_page_url(array('brand'=>$editing_invoice->brand,'view'=>'form','type'=>$editing_invoice->document_type,'edit'=>$editing_invoice->id)))); ?>">اصلاح فاکتور تسویه‌شده</a>
                    <?php endif; ?><?php if(!$is_readonly_invoice && zigurat_invoice_can_branch($editing_invoice)): ?><a class="invoice-branch-action" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$editing_invoice->brand,'view'=>'form','type'=>$editing_invoice->document_type,'branch_from'=>$editing_invoice->id))); ?>">ایجاد فرعی بعدی</a><?php endif; ?><?php endif; ?><?php if ($is_readonly_invoice): ?><a href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$brand,'view'=>'list'))); ?>">بازگشت به فهرست</a><?php endif; ?><?php if ($editing_invoice): ?><?php if ($editing_invoice->document_type === 'proforma' && !zigurat_invoice_get_conversion($editing_invoice->id)): ?><a class="invoice-convert-action" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$editing_invoice->brand,'view'=>'form','type'=>'invoice','from_proforma'=>$editing_invoice->id))); ?>">تبدیل به فاکتور</a><?php endif; ?><?php endif; ?></div>
                    <?php if ($form_error): ?><div class="invoice-notice invoice-save-result is-error no-print" id="invoice-save-result" role="alert"><?php echo esc_html($form_error->get_error_message()); ?></div><?php elseif (!empty($_GET['invoice-status']) && $_GET['invoice-status'] === 'saved'): ?><div class="invoice-notice invoice-save-result is-success no-print" id="invoice-save-result" role="status"><?php echo esc_html(zigurat_invoice_document_label($document_type)); ?> ذخیره شد.</div><?php else: ?><span id="invoice-save-result" aria-hidden="true"></span><?php endif; ?>
                </form>
            <?php elseif ($view === 'trash' && current_user_can('manage_options')): ?>
                <?php get_template_part('template-parts/invoice-trash', null, array('brand'=>$brand, 'list_error'=>$list_error)); ?>
            <?php else: ?>
                <?php
                $has_type_filter = array_key_exists('filter_type', $_GET);
                $has_tax_year_filter = array_key_exists('tax_year', $_GET);
                $list_type = $has_type_filter ? sanitize_key(wp_unslash($_GET['filter_type'])) : '';
                $list_status = isset($_GET['filter_status']) ? sanitize_key(wp_unslash($_GET['filter_status'])) : '';
                $list_buyers = zigurat_invoice_sanitize_customer_names(isset($_GET['filter_buyers']) ? wp_unslash($_GET['filter_buyers']) : array());
                $list_payment_status = isset($_GET['filter_payment_status']) ? sanitize_key(wp_unslash($_GET['filter_payment_status'])) : '';
                $list_tax_filter = zigurat_invoice_tax_filter($brand === 'official' ? ($_GET['filter_tax_status'] ?? '') : '', $brand === 'official' ? ($_GET['filter_tax_submission_quarter'] ?? 0) : 0);
                $list_tax_status = $list_tax_filter['value'];
                $list_submission_quarter = $list_tax_filter['quarter'];
                $list_search = isset($_GET['invoice_search']) ? sanitize_text_field(wp_unslash($_GET['invoice_search'])) : '';
                $list_sort = $invoice_list_sort_selection;
                $list_page_size = zigurat_invoice_resolve_user_page_size(
                    $_GET['invoice_page_size'] ?? null,
                    $_SERVER['REQUEST_METHOD'] === 'GET' && is_string($_GET['invoice_sort_nonce'] ?? null)
                        ? wp_unslash($_GET['invoice_sort_nonce']) : ''
                );
                $list_page = isset($_GET['invoice_page']) ? max(1, absint($_GET['invoice_page'])) : 1;
                $list_tax_year = $has_tax_year_filter ? absint($_GET['tax_year']) : 0;
                $list_tax_quarter = isset($_GET['tax_quarter']) ? absint($_GET['tax_quarter']) : 0;
                if ($list_type === 'proforma') {
                    $list_payment_status = $list_tax_status = '';
                    $list_submission_quarter = $list_tax_year = $list_tax_quarter = 0;
                }
                if ($list_tax_year > 0) {
                    $list_type = 'invoice';
                }
                if ($list_type !== 'invoice' || $list_tax_year < 1) {
                    $list_tax_year = $list_type === 'invoice' ? $list_tax_year : 0;
                    $list_tax_quarter = 0;
                }
                if ($list_tax_quarter < 1 || $list_tax_quarter > 4) {
                    $list_tax_quarter = 0;
                }
                $tax_years = zigurat_invoice_tax_years($brand);
                $tax_summary = $list_type === 'invoice' && $list_tax_year
                    ? zigurat_invoice_tax_summary($list_tax_year, $brand)
                    : array();
                $year_summary = (object) array('invoice_count'=>0, 'grand_total'=>0, 'net_total'=>0, 'tax_amount'=>0, 'paid_amount'=>0, 'balance'=>0);
                foreach ($tax_summary as $quarter_summary) {
                    $year_summary->invoice_count += (int) $quarter_summary->invoice_count;
                    $year_summary->grand_total += (int) $quarter_summary->grand_total;
                    $year_summary->net_total += (int) $quarter_summary->net_total;
                    $year_summary->tax_amount += (int) $quarter_summary->tax_amount;
                    $year_summary->paid_amount += (int) $quarter_summary->paid_amount;
                    $year_summary->balance += (int) $quarter_summary->balance;
                }
                $invoice_list = zigurat_invoice_list(array(
                    'brand'=>$brand,
                    'sort'=>$list_sort,
                    'type'=>$list_type,
                    'status'=>$list_status,
                    'customer_names'=>$list_buyers,
                    'payment_status'=>$list_payment_status,
                    'tax_status'=>$list_tax_status,
                    'submission_quarter'=>$list_submission_quarter,
                    'search'=>$list_search,
                    'tax_year'=>$list_tax_year,
                    'tax_quarter'=>$list_tax_quarter,
                    'page'=>$list_page,
                    'per_page'=>$list_page_size,
                    'include_matching_ids'=>true,
                ));
                $list_return_url = zigurat_invoice_page_url(array(
                    'brand'                => $brand,
                    'view'                 => 'list',
                    'filter_type'          => $list_type,
                    'filter_buyers'        => $list_buyers,
                    'filter_payment_status'=> $list_payment_status,
                    'filter_tax_status'    => $list_tax_status,
                    'filter_tax_submission_quarter' => $list_submission_quarter,
                    'invoice_search'       => $list_search,
                    'tax_year'             => $list_tax_year,
                    'tax_quarter'          => $list_tax_quarter,
                    'invoice_page'         => $list_page,
                    'sort'                 => $list_sort,
                ));
                ?>
                <?php $excel_url=wp_nonce_url(zigurat_invoice_page_url(array('brand'=>$brand,'view'=>'export','filter_type'=>$list_type,'filter_buyers'=>$list_buyers,'filter_payment_status'=>$list_payment_status,'filter_tax_status'=>$list_tax_status,'invoice_search'=>$list_search,'tax_year'=>$list_tax_year,'tax_quarter'=>$list_tax_quarter,'filter_tax_submission_quarter'=>$list_submission_quarter,'sort'=>$list_sort)),'zigurat_invoice_export'); ?>
                <div class="invoice-list-heading"><h2>لیست فاکتورها</h2><div class="invoice-list-heading__actions no-print"><strong><?php echo esc_html(number_format_i18n($invoice_list['total'])); ?> سند</strong><a class="invoice-excel-button" href="<?php echo esc_url($excel_url); ?>">خروجی اکسل</a></div></div>
                <?php if ($list_error): ?><div class="invoice-notice is-error" role="alert"><?php echo esc_html($list_error->get_error_message()); ?></div><?php elseif (!empty($_GET['invoice-status']) && $_GET['invoice-status'] === 'saved-locked'): ?><div class="invoice-notice is-success">فاکتور ذخیره و قفل شد.</div><?php elseif (!empty($_GET['invoice-status']) && $_GET['invoice-status'] === 'deleted'): ?><div class="invoice-notice is-success">فاکتور حذف شد، به سطل زباله رفت و شماره آن آزاد شد.</div><?php endif; ?>
                <form class="invoice-list-filters no-print" method="get">
                    <?php wp_nonce_field('zigurat_invoice_sort_preference', 'invoice_sort_nonce', false); ?>
                    <input type="hidden" name="invoice_brand" value="<?php echo esc_attr($brand); ?>">
                    <input type="hidden" name="invoice_view" value="list">
                    <input type="hidden" name="tax_quarter" value="<?php echo esc_attr($list_tax_quarter); ?>">
                    <label>نوع سند<select name="filter_type"><option value="">همه</option><option value="proforma" <?php selected($list_type,'proforma'); ?>>پیش‌فاکتور</option><option value="invoice" <?php selected($list_type,'invoice'); ?>>فاکتور</option></select></label>
                    <div class="invoice-buyer-filter" data-buyer-filter data-buyer-brand="<?php echo esc_attr($brand); ?>"><span>خریدار</span><button type="button" class="invoice-buyer-filter__trigger" data-buyer-toggle aria-haspopup="true" aria-expanded="false"><span data-buyer-summary><?php echo $list_buyers ? esc_html(number_format_i18n(count($list_buyers)) . ' خریدار انتخاب شد') : 'همه خریداران'; ?></span><span aria-hidden="true">⌄</span></button><div class="invoice-buyer-filter__panel" data-buyer-panel hidden><div class="invoice-buyer-filter__selected" data-buyer-selected><?php foreach ($list_buyers as $buyer_name): ?><span class="invoice-buyer-chip" data-buyer-chip><span><?php echo esc_html($buyer_name); ?></span><input type="hidden" name="filter_buyers[]" value="<?php echo esc_attr($buyer_name); ?>"><button type="button" data-remove-buyer aria-label="حذف خریدار <?php echo esc_attr($buyer_name); ?>">×</button></span><?php endforeach; ?></div><input type="search" data-buyer-search placeholder="نام خریدار را جستجو کنید" autocomplete="off" aria-label="جستجوی خریدار"><div class="invoice-buyer-filter__results" data-buyer-results role="listbox" aria-live="polite"><small>برای جستجو حداقل دو حرف وارد کنید.</small></div></div></div>
                    <label>پرداخت<select name="filter_payment_status" <?php disabled($list_type, 'proforma'); ?>><option value="">همه</option><option value="unpaid" <?php selected($list_payment_status,'unpaid'); ?>>پرداخت‌نشده</option><option value="settled" <?php selected($list_payment_status,'settled'); ?>>تسویه کامل</option></select></label>
                    <?php if ($brand === 'official') get_template_part('template-parts/invoice-tax-quarter-filter', null, array('filter'=>$list_tax_status, 'quarter'=>$list_submission_quarter, 'disabled'=>$list_type === 'proforma')); ?>
                    <label><?php echo $brand === 'official' ? 'سال مالیاتی' : 'سال گزارش'; ?><select name="tax_year"><option value="0">همه سال‌ها</option><?php foreach ($tax_years as $tax_year): ?><option value="<?php echo esc_attr($tax_year); ?>" <?php selected($list_tax_year, $tax_year); ?>><?php echo esc_html($tax_year); ?></option><?php endforeach; ?></select></label>
                    <label>جستجو<input type="search" name="invoice_search" value="<?php echo esc_attr($list_search); ?>" placeholder="شماره، خریدار یا نام پروژه"></label>
                    <?php get_template_part('template-parts/invoice-sort-control', null, array('sort'=>$list_sort)); ?>
                    <label>تعداد در هر صفحه<select name="invoice_page_size">
                        <?php foreach (zigurat_invoice_page_size_options() as $size): ?>
                            <option value="<?php echo esc_attr($size); ?>" <?php selected($list_page_size, $size); ?>><?php echo esc_html(number_format_i18n($size)); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <button type="submit">اعمال فیلتر</button>
                    <?php if($list_type||$list_buyers||$list_status||$list_payment_status||$list_tax_status||$list_search||$list_tax_year||$list_tax_quarter||$list_submission_quarter): ?><a href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$brand,'view'=>'list','filter_type'=>'','tax_year'=>0,'sort'=>$list_sort))); ?>">حذف فیلتر</a><?php endif; ?>
                </form>
                    <div class="invoice-filter-totals"><span>جمع کل نتایج لیست: <strong><?php echo esc_html(zigurat_invoice_format_money($invoice_list['totals']['grand_total'])); ?></strong></span><span>جمع پس از کسورات: <strong><?php echo esc_html(zigurat_invoice_format_money($invoice_list['totals']['net_total'])); ?></strong></span><span>ماندهٔ خالص فاکتورها: <strong><?php echo esc_html(zigurat_invoice_format_money($invoice_list['totals']['net_balance'])); ?></strong></span></div>
                <?php if ($tax_summary): ?>
                    <section class="invoice-tax-period no-print" aria-labelledby="invoice-tax-period-title">
                        <div class="invoice-tax-period__heading">
                            <div><span>گزارش‌های سال <?php echo esc_html($list_tax_year); ?></span><h3 id="invoice-tax-period-title">خلاصه سالانه و فصلی فاکتورهای <?php echo $brand === 'official' ? 'رسمی' : 'غیررسمی'; ?></h3></div>
                            <a class="<?php echo $list_tax_quarter === 0 ? 'is-active' : ''; ?>" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$brand,'view'=>'list','filter_type'=>'invoice','filter_buyers'=>$list_buyers,'invoice_search'=>$list_search,'tax_year'=>$list_tax_year,'tax_quarter'=>0,'filter_tax_submission_quarter'=>$list_submission_quarter,'sort'=>$list_sort))); ?>">نمایش کل سال</a>
                        </div>
                        <div class="invoice-tax-cards">
                            <a class="invoice-tax-card invoice-tax-card--year <?php echo $list_tax_quarter === 0 ? 'is-active' : ''; ?>" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$brand,'view'=>'list','filter_type'=>'invoice','filter_buyers'=>$list_buyers,'invoice_search'=>$list_search,'tax_year'=>$list_tax_year,'tax_quarter'=>0,'filter_tax_submission_quarter'=>$list_submission_quarter,'sort'=>$list_sort))); ?>">
                                <header><strong>گزارش سالانه <?php echo esc_html($list_tax_year); ?></strong><span><?php echo esc_html(number_format_i18n((int) $year_summary->invoice_count)); ?> فاکتور</span></header>
                                <dl>
                                    <div><dt>فروش کل سال</dt><dd><?php echo esc_html(zigurat_invoice_format_money($year_summary->grand_total)); ?></dd></div>
                                    <div><dt>فروش پس از کسورات</dt><dd><?php echo esc_html(zigurat_invoice_format_money($year_summary->net_total)); ?></dd></div>
                                    <div><dt>مالیات کل</dt><dd><?php echo esc_html(zigurat_invoice_format_money($year_summary->tax_amount)); ?></dd></div>
                                    <div><dt>پرداختی کل</dt><dd><?php echo esc_html(zigurat_invoice_format_money($year_summary->paid_amount)); ?></dd></div>
                                    <div><dt>مانده کل</dt><dd><?php echo esc_html(zigurat_invoice_format_money($year_summary->balance)); ?></dd></div>
                                </dl>
                            </a>
                            <?php foreach ($tax_summary as $quarter=>$quarter_summary): ?>
                                <a class="invoice-tax-card <?php echo $list_tax_quarter === (int) $quarter ? 'is-active' : ''; ?>" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$brand,'view'=>'list','filter_type'=>'invoice','filter_buyers'=>$list_buyers,'invoice_search'=>$list_search,'tax_year'=>$list_tax_year,'tax_quarter'=>$quarter,'filter_tax_submission_quarter'=>$list_submission_quarter,'sort'=>$list_sort))); ?>">
                                    <header><strong><?php echo esc_html(zigurat_invoice_tax_quarter_label($quarter)); ?></strong><span><?php echo esc_html(number_format_i18n((int) $quarter_summary->invoice_count)); ?> فاکتور</span></header>
                                    <dl>
                                        <div><dt>فروش کل</dt><dd><?php echo esc_html(zigurat_invoice_format_money($quarter_summary->grand_total)); ?></dd></div>
                                        <div><dt>فروش پس از کسورات</dt><dd><?php echo esc_html(zigurat_invoice_format_money($quarter_summary->net_total)); ?></dd></div>
                                        <div><dt>مالیات</dt><dd><?php echo esc_html(zigurat_invoice_format_money($quarter_summary->tax_amount)); ?></dd></div>
                                        <div><dt>پرداختی</dt><dd><?php echo esc_html(zigurat_invoice_format_money($quarter_summary->paid_amount)); ?></dd></div>
                                        <div><dt>مانده</dt><dd><?php echo esc_html(zigurat_invoice_format_money($quarter_summary->balance)); ?></dd></div>
                                    </dl>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <p>آمار سالانه و فصلی فقط از فاکتورهای <?php echo $brand === 'official' ? 'رسمی' : 'غیررسمی'; ?> صادرشده محاسبه می‌شود؛ پیش‌نویس‌ها و پیش‌فاکتورها در گزارش وارد نمی‌شوند.</p>
                    </section>
                <?php endif; ?>
                <section class="invoice-selection-summary no-print" data-invoice-selection-summary data-selection-brand="<?php echo esc_attr($brand); ?>" data-selection-matches="<?php echo esc_attr(wp_json_encode($invoice_list['matching_ids'])); ?>" aria-hidden="true" aria-live="polite">
                    <div class="invoice-selection-summary__title"><strong><span data-selection-count>۰</span> سند انتخاب‌شده</strong><small>برای لغو انتخاب، دوباره روی ردیف کلیک کنید.</small></div>
                    <dl>
                        <div><dt>جمع مبلغ نهایی</dt><dd data-selection-grand>۰ ریال</dd></div>
                        <div><dt>جمع مبلغ پس از کسر کسورات</dt><dd data-selection-net>۰ ریال</dd></div>
                        <?php if ($brand === 'official'): ?><div><dt>جمع مالیات</dt><dd data-selection-tax>۰ ریال</dd></div><?php endif; ?>
                        <div><dt>جمع پرداختی</dt><dd data-selection-paid>۰ ریال</dd></div>
                        <div><dt>جمع مانده خالص</dt><dd data-selection-balance>۰ ریال</dd></div>
                    </dl>
                    <div class="invoice-selection-actions"><small data-selection-outside></small>
                    <button type="button" data-selection-view>مشاهدهٔ انتخاب‌ها</button>
                    <button type="button" data-selection-clear>پاک‌کردن انتخاب‌ها</button></div>
                    <dialog class="invoice-selection-dialog" data-selection-dialog aria-labelledby="invoice-selection-title">
                        <h2 id="invoice-selection-title">فاکتورهای انتخاب‌شده</h2>
                        <ul data-selection-items></ul>
                        <button type="button" data-selection-close autofocus>بستن</button>
                    </dialog>
                </section>
                <section class="invoice-list-stats no-print" aria-label="آمار فاکتورهای نتایج فیلتر فعلی">
                    <?php
                    $stat_labels = array(
                        'invoices' => 'فاکتورها',
                        'settled' => 'تسویه‌شده',
                        'unsettled' => 'تسویه‌نشده',
                        'proformas' => 'پیش‌فاکتورها',
                    );
                    if ($brand === 'official') {
                        $stat_labels['submitted'] = 'ثبت‌شده در مؤدیان';
                        $stat_labels['not_submitted'] = 'ثبت‌نشده در مؤدیان';
                    }
                    foreach ($stat_labels as $stat_key => $stat_label):
                        ?>
                        <span><?php echo esc_html($stat_label); ?> <strong><?php echo esc_html(number_format_i18n($invoice_list['counts'][$stat_key])); ?></strong></span>
                    <?php endforeach; ?>
                </section>
                <div class="invoice-list-table-wrap">
                    <table class="invoice-list-table">
                        <thead><tr><th>شماره</th><th>نوع سند</th><th>تاریخ</th><th>خریدار</th><th>نام پروژه</th><th>جمع کل</th><th>وضعیت / پرداختی</th><?php if ($brand === 'official'): ?><th>سامانه مؤدیان</th><?php endif; ?><th>عملیات</th></tr></thead>
                        <tbody>
                        <?php if ($invoice_list['items']): foreach ($invoice_list['items'] as $row): ?>
                            <?php $conversion = $row->document_type === 'proforma' ? zigurat_invoice_get_conversion($row->id) : null; $latest_correction = $row->brand === 'official' && $row->document_type === 'invoice' && ($row->tax_subject ?? 'original') === 'original' ? zigurat_invoice_get_latest_correction($row->id) : null; $row_accounting = zigurat_invoice_accounting_totals($row->grand_total ?? 0, $row->deduction_amount ?? 0, $row->paid_amount ?? 0, $row->document_type); ?>
                            <tr id="invoice-row-<?php echo (int) $row->id; ?>" class="invoice-list-row--<?php echo esc_attr($row->document_type); ?> <?php echo !empty($row->number_suffix) ? 'invoice-list-row--branch' : ''; ?> <?php echo $row->document_type === 'invoice' && ($row->payment_status ?? '') === 'settled' ? 'invoice-list-row--settled' : ''; ?>" data-invoice-selectable data-selection-label="<?php echo esc_attr(zigurat_invoice_object_number($row) . ' - ' . $row->customer_name); ?>" data-grand-total="<?php echo esc_attr((int) $row->grand_total); ?>" data-deduction-amount="<?php echo esc_attr((int) ($row->deduction_amount ?? 0)); ?>" data-tax-amount="<?php echo esc_attr((int) $row->tax_amount); ?>" data-paid-amount="<?php echo esc_attr((int) $row->paid_amount); ?>" data-balance="<?php echo esc_attr((int) $row->balance); ?>" data-net-balance="<?php echo esc_attr((int) $row_accounting['net_balance']); ?>" tabindex="0" aria-selected="false">
                                <td><strong><bdi class="invoice-number" dir="ltr"><?php echo esc_html(zigurat_invoice_object_number($row)); ?></bdi></strong></td>
                                <td class="invoice-document-cell <?php echo $row->status === 'draft' ? 'invoice-document-cell--draft' : ''; ?>"><span class="invoice-document-type"><span class="invoice-document-type__label"><?php echo esc_html($row->document_type === 'proforma' ? 'پیش‌فاکتور' : 'فاکتور'); ?></span><?php if ($row->status === 'draft'): ?><span class="invoice-draft-badge">پیش‌نویس</span><?php endif; ?></span></td>
                                <td><?php echo esc_html($row->issue_date); ?></td>
                                <td><?php echo esc_html($row->customer_name); ?></td>
                                <td><?php echo esc_html($row->project_name ?: '—'); ?></td>
                                <td><?php echo esc_html(zigurat_invoice_format_money($row->grand_total)); ?></td>
                                <td><?php if ($row->document_type === 'invoice'): ?><?php $payment_state = in_array(($row->payment_status ?? ''), array('unpaid','partial','settled'), true) ? $row->payment_status : 'unpaid'; ?><span class="invoice-payment-summary"><?php if ($payment_state === 'settled'): ?><span class="invoice-payment-badge invoice-payment-badge--settled" title="وضعیت خودکار بر اساس مانده خالص و مبلغ پرداختی">تسویه کامل</span><?php endif; ?><span class="invoice-payment-summary__amount">پرداختی: <?php echo esc_html(zigurat_invoice_format_money((int) ($row->paid_amount ?? 0))); ?></span><span class="invoice-payment-summary__balance <?php echo $row_accounting['net_balance'] === 0 ? 'is-settled' : ''; ?>" title="مانده خالص پس از کسر کسورات">خالص: <?php echo esc_html(zigurat_invoice_format_money((int) $row_accounting['net_balance'])); ?></span></span><?php else: ?>—<?php endif; ?></td>
                                <?php if ($brand === 'official'): ?><td><?php get_template_part('template-parts/invoice-tax-status', null, array('invoice'=>$row,'return_url'=>$list_return_url)); ?></td><?php endif; ?>
                                <td>
                                    <a href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$row->brand,'view'=>'form','type'=>$row->document_type,'edit'=>$row->id))); ?>"><?php echo zigurat_invoice_is_locked($row) ? 'مشاهده' : 'اصلاح'; ?></a>
                                    <?php get_template_part('template-parts/invoice-copy-menu', null, array('invoice' => $row)); ?>
                                    <a href="<?php echo esc_url(zigurat_invoice_page_url(array('view'=>'print','id'=>$row->id))); ?>" target="_blank" rel="noopener">چاپ</a>
                                    <?php if (empty($row->parent_invoice_id) && zigurat_invoice_can_branch($row)): ?>
                                        <a class="invoice-branch-action" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$row->brand,'view'=>'form','type'=>$row->document_type,'branch_from'=>$row->id))); ?>">ایجاد انشعاب</a>
                                    <?php endif; ?>
                                    <?php if ($row->document_type === 'proforma' && !$conversion): ?>
                                        <a class="invoice-convert-action" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$row->brand,'view'=>'form','type'=>'invoice','from_proforma'=>$row->id))); ?>">تبدیل به فاکتور</a>
                                    <?php elseif ($conversion): ?>
                                        <a class="invoice-converted-link" href="<?php echo esc_url(zigurat_invoice_page_url(array('brand'=>$conversion->brand,'view'=>'form','type'=>'invoice','edit'=>$conversion->id))); ?>">فاکتور <bdi class="invoice-number" dir="ltr"><?php echo esc_html(zigurat_invoice_object_number($conversion)); ?></bdi></a>
                                    <?php endif; ?>
                                    <?php if ($latest_correction): ?><a class="invoice-converted-link" href="<?php echo esc_url(zigurat_invoice_page_url(array('view'=>'print','id'=>$latest_correction->id))); ?>" target="_blank" rel="noopener">اصلاحیه <?php echo esc_html(zigurat_invoice_object_number($latest_correction)); ?></a><?php endif; ?>
                                    <?php if (zigurat_is_manager() && empty($row->has_related_documents)): ?><form class="invoice-delete-form" method="post" data-invoice-delete-form data-invoice-number="<?php echo esc_attr(zigurat_invoice_object_number($row)); ?>"><input type="hidden" name="delete_invoice" value="1"><input type="hidden" name="invoice_id" value="<?php echo (int) $row->id; ?>"><input type="hidden" name="invoice_return_url" value="<?php echo esc_url($list_return_url); ?>"><?php wp_nonce_field('zigurat_delete_invoice_' . $row->id, 'invoice_delete_nonce'); ?><button type="submit">حذف</button></form><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="<?php echo $brand === 'official' ? '10' : '9'; ?>">هنوز فاکتوری ثبت نشده است.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($invoice_list['pages'] > 1): ?>
                    <nav class="invoice-pagination no-print" aria-label="صفحه‌بندی فاکتورها">
                        <?php echo wp_kses_post(paginate_links(array(
                            'base'      => esc_url_raw(add_query_arg('invoice_page', '%#%', zigurat_invoice_page_url(array('brand'=>$brand,'view'=>'list','filter_type'=>$list_type,'filter_buyers'=>$list_buyers,'filter_payment_status'=>$list_payment_status,'filter_tax_status'=>$list_tax_status,'invoice_search'=>$list_search,'tax_year'=>$list_tax_year,'tax_quarter'=>$list_tax_quarter,'filter_tax_submission_quarter'=>$list_submission_quarter,'sort'=>$list_sort)))),
                            'format'    => '',
                            'current'   => $invoice_list['page'],
                            'total'     => $invoice_list['pages'],
                            'prev_text' => 'قبلی',
                            'next_text' => 'بعدی',
                            'type'      => 'plain',
                        ))); ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div></main>
<?php get_footer(); ?>
