<?php
if (!defined('ABSPATH')) {
    exit;
}

$invoice = $args['invoice'];
if (!empty($invoice->parent_invoice_id)) {
    return;
}
$labels = array('official' => 'کپی در رسمی', 'unofficial' => 'کپی در غیررسمی');
$other_brand = $invoice->brand === 'official' ? 'unofficial' : 'official';
?>
<div class="invoice-status-quick invoice-copy-menu" data-status-quick>
    <button type="button" class="invoice-copy-action" data-status-menu-toggle aria-expanded="false">کپی</button>
    <div class="invoice-status-quick__menu invoice-copy-menu__options" data-status-menu hidden>
        <?php foreach (array($invoice->brand, $other_brand) as $destination): ?>
            <a href="<?php echo esc_url(zigurat_invoice_page_url(array(
                'brand' => $destination,
                'view' => 'form',
                'type' => $invoice->document_type,
                'copy_from' => $invoice->id,
            ))); ?>"><?php echo esc_html($labels[$destination]); ?></a>
        <?php endforeach; ?>
    </div>
</div>
