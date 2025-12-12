<?php
require __DIR__ . '/vendor/autoload.php';

use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\EscposImage;

// GET order data
// $orderJson = $_POST['order'] ?? null;
$orderJson = html_entity_decode($_POST['order'] ?? '');
if (!$orderJson) die("No order data received!");

// Decode JSON as object
$order = json_decode($orderJson);
if (!$order) die("Invalid order data!");

// Printer config

$port = 9100;

$redirectUrl = $order->redirect_url;
try {
    $connector = new NetworkPrintConnector($order->branch->ip, $port);
    $printer = new Printer($connector);

    // === Logo ===
    $logoPath = "https://testlink.doodlendash.com/loop/public/NEEEE.png";
    $imageData = @file_get_contents($logoPath);
    if ($imageData) {
        $src = @imagecreatefromstring($imageData);
        if ($src) {
            $maxWidth = 280;
            $ratio = imagesx($src) / imagesy($src);
            $newHeight = intval($maxWidth / $ratio);
            $resized = imagecreatetruecolor($maxWidth, $newHeight);
            imagecopyresampled($resized, $src, 0,0,0,0,$maxWidth,$newHeight,imagesx($src),imagesy($src));
            imagefilter($resized, IMG_FILTER_GRAYSCALE);
            imagefilter($resized, IMG_FILTER_CONTRAST, 25);
            imagefilter($resized, IMG_FILTER_BRIGHTNESS, 25);
            $tmpLogo = sys_get_temp_dir().'/loop_logo_bw.png';
            imagepng($resized, $tmpLogo);
            imagedestroy($src);
            imagedestroy($resized);

            $logo = EscposImage::load($tmpLogo, false);
            if ($logo) {
                $printer->setJustification(Printer::JUSTIFY_CENTER);
                $printer->bitImage($logo);
            }
        }
    }

    // === Header ===
    $printer->feed();
    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->setEmphasis(true);
    $printer->setTextSize(2,2);
    $printer->text("ORDER RECEIPT\n");
    $printer->setTextSize(1,1);
    $printer->setEmphasis(false);
    $printer->text(str_repeat('=',40)."\n");

    // === Branch info ===
    $printer->text($order->branch->address."\n");
    $printer->text('Ph: '.$order->branch->phone."\n");
    $printer->text(str_repeat('-',40)."\n");

     // === SALE RECEIPT HEADER ===
            $queueNumber = $order->queue_number ?? 0;

            $printer->setJustification(Printer::JUSTIFY_CENTER);

            // 🔥 Double size + bold for strong emphasis
            $printer->selectPrintMode(Printer::MODE_DOUBLE_WIDTH | Printer::MODE_DOUBLE_HEIGHT);
            $printer->setEmphasis(true);

            // Build dynamic width based on queue number length
            $len = strlen($queueNumber);
            $width = $len + 6; // padding + borders

            $top    = "┌" . str_repeat("─", $width) . "┐\n";
            $middle = "│   {$queueNumber}   │\n";
            $bottom = "└" . str_repeat("─", $width) . "┘\n";

            // Print box
            $printer->text($top);
            $printer->text($middle);
            $printer->text($bottom);

            // Reset styling
            $printer->selectPrintMode();
            $printer->setEmphasis(false);
            $printer->setJustification();

            // 2️⃣ SALE RECEIPT header below queue number
           // $printer->setReverseColors(true);      // Background reverse
            $printer->setEmphasis(true);           // Bold
            $printer->text(str_pad("SALE RECEIPT", 48, ' ', STR_PAD_BOTH)."\n");
            //$printer->setReverseColors(false);
            $printer->setEmphasis(false);

                // Divider line
                $printer->text(str_repeat('=', 48) . "\n");
    // === Order details ===
    $printer->setJustification(Printer::JUSTIFY_LEFT);
    $date = isset($order->created_at) ? date('d M Y h:i A', strtotime($order->created_at)) : 'N/A';
    $printer->text("Order#: {$order->order_uid}\n");
    $printer->text("Date: $date\n");
    $printer->text("Cashier: {$order->staff->first_name} {$order->staff->last_name}\n");
    $printer->text('Customer: '.($order->customer_name ?? 'N/A')."\n");
    $printer->text(str_repeat('-',40)."\n");

        /* === ORDER NOTE === */
    if (!empty($order->order_note)) {
        $printer->setEmphasis(true);
        $printer->text("Order Note:\n");
        $printer->setEmphasis(false);
        $printer->text(wordwrap($order->order_note, 38, "\n") . "\n");
    }

    $printer->text(str_repeat('-', 40) . "\n");

    // === Items ===
    $printer->setEmphasis(true);
    $printer->text(sprintf("%-4s %-22s %6s %8s\n", 'Qty','Item','Rate','Total'));
    $printer->setEmphasis(false);
    $printer->text(str_repeat('-',40)."\n");

    $subtotal = 0;
    $addonSubtotal_all = 0;
    foreach ($order->items as $item) {
        $name = strtoupper($item->product_name).' ('.strtoupper($item->category_name).')';
        $qty = $item->quantity ?? 1;
        $rate = number_format($item->price,0);
        $total = number_format($item->price * $qty,0);
        $subtotal += $item->price * $qty;

        $printer->text(sprintf("%-4s %-22s %6s %8s\n",$qty,substr($name,0,22),$rate,$total));

        // if (!empty($item->notes)) {
        //     $printer->text("Note: ".wordwrap(strtoupper($item->notes),32,"\n      ",true)."\n");
        // }

    
    $addonSubtotal = 0;

    if (!empty($item->addon_details)) {

        $addonDetails = $item->addon_details;
        $addonArray   = $item->addonArray;

        foreach ($addonDetails as $addon) {
        $match = null;

        foreach ($addonArray as $a) {

            // Check both are object properties now
            if (isset($a->ing_id) && $a->ing_id == $addon->id) {
                $match = $a;
                break;
            }
        }
 
          $price = $match->price ?? 0;
          //print_r($price);

            $addonSubtotal += ($price * $qty);
            $printer->text('    + '.wordwrap($addon->name, 22).' Rs '.number_format($price, 2)."\n");
          
            
        }
    };

    $addonSubtotal_all += $addonSubtotal;

    // === NOTES under item ===
    if (!empty($item->notes)) {
        $printer->text("Note :".wordwrap(strtoupper($item->notes), 32, "\n      ", true)."\n");
    }
     

   $printer->text(str_repeat('-', 40)."\n");
}
 

    // === Totals ===
      $totalBeforeTax = $subtotal + $addonSubtotal_all;
      $gst = $order->tax ?? ($totalBeforeTax * 0.15);
      $discount =  number_format($order->discount ?? 0, 2) ?? 0;
      $net = $order->final_amount ?? ($totalBeforeTax + $gst - $discount);

            $printer->setJustification(Printer::JUSTIFY_RIGHT);

            $printer->setEmphasis(true);
            $printer->setUnderline(1); // Single underline
            $printer->text("SUMMARY\n");

            $printer->setUnderline(false);
            $printer->setEmphasis(false);

            $printer->text(sprintf("%-25s %13.2f\n", 'Items Subtotal:', $subtotal));
            $printer->text(sprintf("%-25s %13.2f\n", 'Addons Total:', $addonSubtotal_all));
            $printer->text(sprintf("%-25s %13.2f\n", 'GST ('.($order->tax_percent ?? 0).'%):', $gst));
            $printer->text(sprintf("%-25s %13.2f\n", 'Discount:', $discount));

            $printer->setEmphasis(true);
            $printer->text(sprintf("%-25s %13.2f\n", 'Net Total:', $net));
            $printer->setEmphasis(false);
            $changeReturn = $order->change_return ?? 0;
            $printer->text(sprintf("%-25s %13.2f\n", 'Change Return:', $changeReturn));

            $printer->feed();
            // === PAYMENT INFO ===
            $printer->setJustification(Printer::JUSTIFY_LEFT);
            $printer->setEmphasis(true);
            $printer->text('Payment Mode: '.ucfirst($order->payment->payment_method??'N/A')."\n");
            $printer->setEmphasis(false);
            $printer->text(str_repeat('-', 40)."\n");

    // Footer
    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->text("Thank you for dining with us!\n");
    $printer->text(str_repeat('=',40)."\n");
    $printer->text("!!! FOR THE LOVE OF FOOD !!!\n");
    $printer->text("Powered by DoodlenDash\n");
    $printer->text("https://doodlendash.com\n");
    $printer->feed(2);

    $printer->cut();
    $printer->close();
if ($redirectUrl === null || $redirectUrl === "") {
    echo "<script>window.close();</script>";
    exit;
}
  $_SESSION['message'] = "Receipt printed successfully!";
header("Location: $redirectUrl");

} catch (Exception $e) {
    echo json_encode(['status'=>false,'message'=>$e->getMessage()]);
}
