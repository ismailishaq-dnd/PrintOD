<?php
require __DIR__ . '/vendor/autoload.php';

use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\EscposImage;

$stationsJson = html_entity_decode($_POST['order'] ?? '');

$stationsData = json_decode(json:html_entity_decode($stationsJson));
$redirectUrl = $stationsData->redirect_url;

// Extract redirect_url if provided

//  print_r($stationsData);
// exit;
if (!$stationsJson) {
    die("❌ Missing stations data!");
}

// $stationsData = json_decode($stationsJson);
// print_r($stationsData);
// exit;
foreach ($stationsData as $stationData) {
    $station = $stationData->station ?? null;
     if (!empty($stationData->station) && is_object($stationData->station)) {
    $station = $stationData->station;
    $order   = $stationData->order;
    $items   = $stationData->items;
    $ip      = $stationData->ip;
    $categoryId = $stationData->category_id;
    $port        = 9100;

/* ---------------------------
    PRINT START
----------------------------*/
try {

    $connector = new NetworkPrintConnector($ip, $port);
    $printer = new Printer($connector);


    /* === LOGO === */
    $logoPath = __DIR__ . "/../public/NEEEE.png"; // adjust path
    $tmpLogo = sys_get_temp_dir() . '/loop_logo_bw.png';

    if (file_exists($logoPath)) {
        $imageData = @file_get_contents($logoPath);
        if ($imageData !== false) {
            $src = @imagecreatefromstring($imageData);
            if ($src) {
                $maxWidth = 280;
                $ratio = imagesx($src) / imagesy($src);
                $newHeight = intval($maxWidth / $ratio);
                $resized = imagecreatetruecolor($maxWidth, $newHeight);

                imagecopyresampled($resized, $src, 0, 0, 0, 0, $maxWidth, $newHeight, imagesx($src), imagesy($src));
                imagefilter($resized, IMG_FILTER_GRAYSCALE);
                imagefilter($resized, IMG_FILTER_CONTRAST, 25);
                imagefilter($resized, IMG_FILTER_BRIGHTNESS, 25);

                imagepng($resized, $tmpLogo);
                imagedestroy($src);
                imagedestroy($resized);

                $logo = EscposImage::load($tmpLogo, false);
                if ($logo) {
                    $printer->setJustification(Printer::JUSTIFY_CENTER);
                    $printer->bitImage($logo);
                    $printer->feed();
                }
            }
        }
    }


    /* === HEADER === */
    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->setEmphasis(true);
    $printer->setTextSize(2, 2);

    $stationName = strtoupper($station->s_name ?? 'UNKNOWN STATION');
    $printer->text("STATION: {$stationName}\n");
    $printer->text(str_repeat('=', 40) . "\n\n");

    $queueNumber = $order->queue_number ?? '';
    //$printer->setReverseColors(true);
    $printer->text(" $queueNumber \n");
  //  $printer->setReverseColors(false);
    $printer->text(str_repeat('=', 40) . "\n");


    $printer->text("KITCHEN ORDER\n");
    $printer->setTextSize(1, 1);
    $printer->setEmphasis(false);
    $printer->text(str_repeat('=', 40) . "\n");


    /* === BASIC INFO === */
    $printer->setJustification(Printer::JUSTIFY_LEFT);
    $printer->text('Order#: ' . ($order->order_uid ?? '-') . "\n");
    $printer->text('Date   : ' . date('d M Y  h:i A', strtotime($order->created_at)) . "\n");

    $cashier = trim(($order->staff->first_name ?? '') . ' ' . ($order->staff->last_name ?? ''));
    $printer->text('Cashier : ' . ($cashier ?: 'N/A') . "\n");

    $printer->text('Type   : ' . strtoupper($order->order_type_label ?? 'TAKE AWAY') . "\n");


    /* === ORDER NOTE === */
    if (!empty($order->note)) {
        $printer->setEmphasis(true);
        $printer->text("📝 Order Note:\n");
        $printer->setEmphasis(false);
        $printer->text(wordwrap($order->note, 38, "\n") . "\n");
    }

    $printer->text(str_repeat('-', 40) . "\n");


    /* === ITEMS === */
    $printer->setEmphasis(true);
    $printer->text(sprintf("%-4s %-24s %-8s\n", 'Qty', 'Item', 'Size'));
    $printer->setEmphasis(false);
    $printer->text(str_repeat('-', 40) . "\n");


    foreach ($items as $item) {

        $name = strtoupper($item->product_variant->product->name ?? 'N/A') . ' (' . strtoupper($item->cat_name ?? '-') . ')';
        $qty = $item->quantity ?? 1;
        $size = strtoupper($item->product_variant->sizes->name ?? '-');

        $printer->text(sprintf("%-4s %-24s %-8s\n", $qty, substr($name, 0, 24), $size));


        /* === ADDONS === */
        $addonJson = $item->addon_details ?? [];
        foreach ($addonJson as $addon) {
            $printer->text('     + ' . strtoupper($addon->name) . "\n");
        }


        /* === ITEM NOTES === */
        if (!empty($item->notes)) {
            $printer->text('  * ' . wordwrap($item->notes, 38, "\n  ") . "\n");
        }


        $printer->text(str_repeat('-', 40) . "\n");
    }


    /* === FOOTER === */
    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->setEmphasis(true);
    $printer->text("*** KITCHEN COPY ***\n");
    $printer->setEmphasis(false);
    $printer->feed(2);
    $printer->cut();
    $printer->close();


} catch (Exception $e) {
    die("❌ Print Error: " . $e->getMessage());
}
    }

}
if ($redirectUrl === null || $redirectUrl === "") {
    echo "<script>window.close();</script>";
    exit;
}
$_SESSION['message'] = "Receipt printed successfully!";
header("Location: $redirectUrl");

