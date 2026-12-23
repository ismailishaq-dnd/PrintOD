<?php
if (!isset($_POST['order']) && isset($_POST['data'])) {
    $_POST['order'] = $_POST['data'];
}
define('IS_REFUND_RECEIPT', true);
require __DIR__ . '/Billrecipt.php';
