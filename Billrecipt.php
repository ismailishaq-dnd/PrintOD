<?php

ignore_user_abort(true);
set_time_limit(60);

require __DIR__.'/vendor/autoload.php';

use Mike42\Escpos\EscposImage;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\Printer;

/* =====================
   HELPER FUNCTIONS
===================== */

function printLine(Printer $printer, $char = '-', $len = 48)
{
    $printer->text(str_repeat($char, $len)."\n");
}

/* =====================
   INPUT
===================== */

$orderJson = html_entity_decode($_POST['order'] ?? '');
if (! $orderJson) {
    exit('No order data received!');
}

$order = json_decode($orderJson);
if (! $order) {
    exit('Invalid order data!');
}

$redirectUrl = '';
$port = 9100;

/* =====================
   PRINT
===================== */

$printers = $order->branch->ip;

if (! is_array($printers)) {
    $printers = [[
        'ip' => $printers,
        'port' => $port ?? 9100,
    ]];
}
$totalPrints = 0;
$totalPrinters = count($printers);
if ($order->payment->payment_method == 'card') {
    $totalPrinters = $totalPrinters + 1;
}
// print_r($order);
// exit;
foreach ($printers as $printerConfig) {
    $printerIpKey = preg_replace('/[^0-9a-zA-Z_]/', '_', (string) ($printerConfig->ip ?? 'default'));
    $lockFile = sys_get_temp_dir() . '/printod_lock_' . $printerIpKey . '.lock';
    $lockFp = @fopen($lockFile, 'c+');
    if ($lockFp) {
        flock($lockFp, LOCK_EX);
    }

    try {

        /*
        |----------------------------------------------------------------------
        | CONDITION TO PRINT TWICE IF PAYMENT IS CARD AND TYPE IS 'branch'
        |----------------------------------------------------------------------
        */
        // Check if the printer is of type "branch" and the payment method is "card"
        $countPrints = 1;
        if ($printerConfig->type == 'branch' && $order->payment->payment_method == 'card') {
            // If the condition is true, set count to 2 (print twice)
            $countPrints = 2;
        }

        // Loop through based on the countPrints
        for ($i = 0; $i < $countPrints; $i++) {
            if ($i > 0) {
                usleep(350000);
            }

            /*
            |----------------------------------------------------------------------
            | CONNECT PRINTER
            |----------------------------------------------------------------------
            */
            $printer = new Printer(
                new NetworkPrintConnector(
                    $printerConfig->ip,
                    $printerConfig->port ?? 9100,
                    3
                )
            );

            /* LOGO */
          
            // $logoPath = __DIR__ . 'images/logo.png';
            $logoPath = __DIR__ . '/images/logo_loop.png';

            if (file_exists($logoPath)) {
                $logo = EscposImage::load($logoPath, false);
                $printer->feed(1);
                $printer->setJustification(Printer::JUSTIFY_CENTER);
                $printer->bitImage($logo);
            }
            

            /* HEADER */
            $printer->feed();
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->setEmphasis(true);
            $printer->setTextSize(2, 2);
            $receiptHeading = "ORDER RECEIPT";
            if (defined('IS_REFUND_RECEIPT') && IS_REFUND_RECEIPT) {
                $receiptHeading = "REFUND RECEIPT";
            } elseif ((defined('IS_PRE_BILL') && IS_PRE_BILL) || !empty($order->is_pre_bill) || (($order->receipt_type ?? '') === 'pre_bill') || (($order->bill_print_status ?? '') === 'pre')) {
                $receiptHeading = "PRE-BILL";
            }
            $printer->text($receiptHeading . "\n");
            $printer->setTextSize(1, 1);
            $printer->setEmphasis(false);
            $printer->text('SNTN: '.($order->branch->SNTN_number ? $order->branch->SNTN_number : 'XXXXXXXX-X')."\n");
            printLine($printer, '=');

            // printLine($printer);

            /* BRANCH */
            if (! empty($order->branch->name)) {
                $printer->setEmphasis(true);
                $printer->setTextSize(2, 1);
                $printer->text(strtoupper($order->branch->name)."\n");
                $printer->setTextSize(1, 1);
                $printer->setEmphasis(false);
                $printer->feed(1);
            }
            $printer->text(($order->branch->address ?? '')."\n");
            $printer->text('Ph: '.$order->branch->phone."\n");
            printLine($printer);    

            /* QUEUE BOX */
            // $queue = $order->queue_number ?? 0;
            // $printer->setJustification(Printer::JUSTIFY_CENTER);
            // // $printer->selectPrintMode(Printer::MODE_DOUBLE_WIDTH | Printer::MODE_DOUBLE_HEIGHT);
            // $printer->setEmphasis(true);

            // $width = strlen($queue) + 2; // Adding space around the queue text

            // // Display the queue text without borders
            // $printer->text("  {$queue}  \n");

            $printer->selectPrintMode();
            $printer->setEmphasis(false);
            $printer->setJustification();

            // $printer->setEmphasis(true);
            // $printer->text(str_pad('SALE RECEIPT', 48, ' ', STR_PAD_BOTH)."\n");
            // $printer->setEmphasis(false);
            printLine($printer, '=', 48);

            if (isset($order->is_duplicate) && $order->is_duplicate == 1) {
                $printer->feed();
                $printer->setJustification(Printer::JUSTIFY_CENTER);
                $printer->setEmphasis(true);
                $printer->setTextSize(2, 1);
                $printer->text("DUPLICATE RECEIPT\n");
                $printer->text("\n");

                $printer->setTextSize(1, 1);
                $printer->setEmphasis(false);
            }

            /* ORDER INFO */
            $printer->setJustification(Printer::JUSTIFY_LEFT);
            $date = date('d M Y h:i A', strtotime($order->created_at ?? 'now'));
            if (isset($order->srb_invoice_number) && $order->srb_invoice_number != '') {
                $printer->text(sprintf("%-30s %17s\n", 'Invoice:', $order->srb_invoice_number));
            } else {
                $printer->text(sprintf("%-38s %9s\n", 'Queue:', $order->queue_number ?? ''));
            }
            $printer->text(sprintf("%-24s %23s\n", 'Date:', $date));
            $printer->text(sprintf("%-20s %27s\n", 'Cashier:', trim(($order->staff->first_name ?? '').' '.($order->staff->last_name ?? ''))));
            $printer->text(sprintf("%-20s %27s\n", 'Customer:', $order->customer_name ?? 'N/A'));
            $printer->text(sprintf("%-20s %27s\n", 'Order Type:', ucfirst($order->order_type ?? '')));
            $pmLabel = ucfirst($order->payment->payment_method ?? ($order->payment_method ?? 'N/A'));
            $chLabel = strtoupper($order->platform ?? ($order->channel ?? 'POS'));
            $printer->text(sprintf("%-20s %27s\n", 'Payment Mode:', $pmLabel . ' / ' . $chLabel));

            /* ORDER NOTE */
            if (! empty($order->order_note)) {
                $printer->setEmphasis(true);
                $printer->text("Order Note:\n");
                $printer->setEmphasis(false);
                $printer->text(wordwrap($order->order_note, 46, "\n")."\n");
            }
            printLine($printer);

            /* ITEMS */
            /* ITEMS HEADER */
            /* Header */
            $printer->setEmphasis(true);
            $printer->text(sprintf("%-4s %-27s %6s %8s\n", 'Qty', 'Item', 'Rate', 'Total'));
            $printer->setEmphasis(false);
            printLine($printer);

            $addonTotal = 0;
            $normalSubtotal = 0;
            $dealSubtotal = 0;

            /* =========================
               GROUP ITEMS (CORE PHP)
            ========================= */
            $groupedItems = [];

            foreach ($order->items as $item) {

                // SAFE deal key
                $dealKey = ! empty($item->deal_id) ? 'deal_'.$item->deal_id : 'normal';

                if (! isset($groupedItems[$dealKey])) {
                    $groupedItems[$dealKey] = [];
                }

                $groupedItems[$dealKey][] = $item;
            }

            /* =========================
               LOOP GROUPED ITEMS
            ========================= */
            foreach ($groupedItems as $dealKey => $items) {

                /* =========================
                   DEAL ITEMS
                ========================= */
                if ($dealKey !== 'normal') {

                    $dealName = $items[0]->deal_name ?? 'Deal';
                    $dealPrice = floatval($items[0]->deal_price ?? 0);

                    // PRINT DEAL HEADER (ONLY ONCE)
                    $printer->setEmphasis(true);
                    $printer->text("🎁 {$dealName} (Rs ".number_format($dealPrice, 2).")\n");
                    $printer->setEmphasis(false);

                    foreach ($items as $item) {

                        $qty = $item->quantity ?? 1;

                        // FIX: deal price only ONCE (not per item multiply)
                        $itemSubtotal = $dealPrice;

                        $dealSubtotal = $dealPrice; // override (not accumulate per item)

                        $catName = strtoupper($item->category_name ?? '');
                        $showCat = (stripos($catName, 'hot') !== false || stripos($catName, 'iced') !== false);
                        $name = strtoupper($item->product_name) . ($showCat ? ' (' . $catName . ')' : '');

                        // ITEM LINE (TREE - WRAP LONG NAMES ACROSS LINES)
                        $dealItemLines = explode("\n", wordwrap($name, 40, "\n", true));
                        $printer->text(sprintf("   ├─ %s\n", $dealItemLines[0]));
                        for ($dIdx = 1; $dIdx < count($dealItemLines); $dIdx++) {
                            $printer->text(sprintf("      %s\n", $dealItemLines[$dIdx]));
                        }

                        /* =========================
                           BOX SELECTIONS
                        ========================= */
                        if (! empty($item->box_selections)) {
                            $boxItemsList = is_string($item->box_selections) 
                                ? json_decode($item->box_selections, true) 
                                : (array) $item->box_selections;

                            if (! empty($boxItemsList)) {
                                $printer->text("    [Box Items]:
");
                                foreach ($boxItemsList as $bItem) {
                                    $bItem = (array) $bItem;
                                    $bName = strtoupper($bItem['name'] ?? 'ITEM');
                                    $bQty = (int) ($bItem['quantity'] ?? 1);
                                    $bVariant = !empty($bItem['variant']) ? ' (' . strtoupper($bItem['variant']) . ')' : '';
                                    $printer->text("      - {$bQty}x " . wordwrap($bName . $bVariant, 32, "\n        ") . "
");
                                }
                            }
                        }

                        /* =========================
                           ADDONS
                        ========================= */
                        $addonSub = 0;

                        if (! empty($item->addon_details)) {
                            foreach ($item->addon_details as $addon) {

                                foreach ($item->addonArray ?? [] as $a) {

                                    if (($a->ing_id ?? null) == $addon->id) {

                                        $addonPrice = floatval($a->price ?? 0);

                                        $addonSub += ($addonPrice * $qty);

                                        $printer->text(
                                            '       + '.wordwrap($addon->name, 22).
                                            ' Rs '.number_format($addonPrice, 2)."\n"
                                        );
                                    }
                                }
                            }
                        }

                        $addonTotal += $addonSub;

                        /* =========================
                           NOTES
                        ========================= */
                        if (! empty($item->notes)) {
                            $printer->text(
                                '       Note: '.wordwrap(strtoupper($item->notes), 32, "\n              ")."\n"
                            );
                        }
                    }

                    // DEAL TOTAL (ONCE)
                    $printer->text(str_repeat('-', 32)."\n");
                    $printer->setEmphasis(true);

                    $printer->text(sprintf(
                        "%-26s %6s\n",
                        'Deal Total:',
                        number_format($dealPrice + $addonTotal, 2)
                    ));

                    $printer->setEmphasis(false);
                    printLine($printer);
                }

                /* =========================
                   NORMAL ITEMS
                ========================= */
                else {

                    foreach ($items as $item) {

                        $qty = $item->quantity ?? 1;
                        $price = floatval($item->price ?? 0);

                        $itemSubtotal = $price * $qty;

                        $normalSubtotal += $itemSubtotal;

                        $catName = strtoupper($item->category_name ?? '');
                        $showCat = (stripos($catName, 'hot') !== false || stripos($catName, 'iced') !== false);
                        $name = strtoupper($item->product_name) . ($showCat ? ' (' . $catName . ')' : '');

                        // MAIN LINE (WRAP LONG NAMES ACROSS LINES)
                        $itemLines = explode("\n", wordwrap($name, 27, "\n", true));
                        $printer->text(sprintf(
                            "%-4s %-27s %6s %8s\n",
                            $qty,
                            $itemLines[0],
                            number_format($price, 0),
                            number_format($itemSubtotal, 0)
                        ));
                        for ($lineIdx = 1; $lineIdx < count($itemLines); $lineIdx++) {
                            $printer->text(sprintf(
                                "%-4s %-27s\n",
                                '',
                                $itemLines[$lineIdx]
                            ));
                        }

                        /* =========================
                           BOX SELECTIONS
                        ========================= */
                        if (! empty($item->box_selections)) {
                            $boxItemsList = is_string($item->box_selections)
                                ? json_decode($item->box_selections, true)
                                : (array) $item->box_selections;

                            if (! empty($boxItemsList)) {
                                $printer->text("    [Box Items]:\n");
                                foreach ($boxItemsList as $bItem) {
                                    $bItem = (array) $bItem;
                                    $bName = strtoupper($bItem['name'] ?? 'ITEM');
                                    $bQty = (int) ($bItem['quantity'] ?? 1);
                                    $bVariant = !empty($bItem['variant']) ? ' (' . strtoupper($bItem['variant']) . ')' : '';
                                    $printer->text("      - {$bQty}x " . wordwrap($bName . $bVariant, 32, "\n        ") . "\n");
                                }
                            }
                        }

                        /* =========================
                           ADDONS
                        ========================= */
                        $addonSub = 0;

                        if (! empty($item->addon_details)) {
                            foreach ($item->addon_details as $addon) {

                                foreach ($item->addonArray ?? [] as $a) {

                                    if (($a->ing_id ?? null) == $addon->id) {

                                        $addonPrice = floatval($a->price ?? 0);

                                        $addonSub += ($addonPrice * $qty);

                                        $printer->text(
                                            '    + '.wordwrap($addon->name, 22).
                                            ' Rs '.number_format($addonPrice, 2)."\n"
                                        );
                                    }
                                }
                            }
                        }

                        $addonTotal += $addonSub;

                        /* =========================
                           NOTES
                        ========================= */
                        if (! empty($item->notes)) {
                            $printer->text(
                                'Note: '.wordwrap(strtoupper($item->notes), 32, "\n      ")."\n"
                            );
                        }

                        printLine($printer);

                        // ADDON SUBTOTAL
                        if ($addonSub > 0) {
                            $printer->text(sprintf(
                                "%-26s %6s\n",
                                "Addon Subtotal (x{$qty})",
                                number_format($addonSub, 2)
                            ));
                            printLine($printer);
                        }
                    }
                }
            }

            /* TOTALS */
            // Final calculation
            $totalBeforeTax = $dealSubtotal + $normalSubtotal + $addonTotal;
            $gst = $order->tax ?? ($totalBeforeTax * 0.15);
            $discount = (float) ($order->discount ?? 0);
            $manualDiscount = (float) ($order->manual_discount ?? 0);
            $posCharges = (float) ($order->pos_charge ?? 0);
            $platformCharges = (float) ($order->platform_charges ?? $order->platform_charge ?? 0);
            $deliveryOrders = (float) ($order->delivery_charges ?? $order->delivery_charge ?? 0);
            $tipAmount = (float) ($order->tip ?? 0);
            $net = $order->final_amount ?? ($totalBeforeTax + $gst + $posCharges + $platformCharges + $deliveryOrders + $tipAmount - ($discount + $manualDiscount));

            $printer->setJustification(Printer::JUSTIFY_LEFT);
            $printer->setEmphasis(true);
            $printer->setUnderline(1);
            $printer->text("SUMMARY\n");
            $printer->setUnderline(false);
            $printer->setEmphasis(false);

            $printer->text(sprintf("%-38s %9.2f\n", 'Items Subtotal:', ($dealSubtotal + $normalSubtotal)));
            $printer->text(sprintf("%-38s %9.2f\n", 'Addons Total:', $addonTotal));
            $printer->text(sprintf("%-38s %9.2f\n", 'SST ('.($order->tax_percent ?? 0).'%):', $gst));
            if ($posCharges > 0) {
                $printer->text(sprintf("%-38s %9.2f\n", 'POS Charges:', $posCharges));
            }
            if ($platformCharges > 0) {
                $printer->text(sprintf("%-38s %9.2f\n", 'Platform Charges:', $platformCharges));
            }
            if ($deliveryOrders > 0) {
                $printer->text(sprintf("%-38s %9.2f\n", 'Delivery Charges:', $deliveryOrders));
            }
            if ($tipAmount > 0) {
                $printer->text(sprintf("%-38s %9.2f\n", 'Tip:', $tipAmount));
            }
            if ($discount > 0) {
                $discountKind = $order->discount_kind ?? 'coupon';
                $couponLabel = $discountKind === 'promotion'
                    ? 'Promo Discount'
                    : ($discountKind === 'other' ? 'Order Discount' : 'Coupon Discount');
                $discountPercent = (string) ($order->discount_percent ?? '');
                if ($discountPercent !== '' && substr($discountPercent, -1) === '%') {
                    $couponLabel .= ' ('.$discountPercent.')';
                }
                $printer->text(sprintf("%-38s %9.2f\n", $couponLabel.':', $discount));
            }
            if (!empty($order->coupon_code)) {
                $printer->text(sprintf("%-38s %9s\n", 'Coupon Code ( '.($order->coupon_code ?? '').' ):', ''));
            }
            if ($manualDiscount > 0) {
                $printer->text(sprintf("%-38s %9.2f\n", 'Discount:', $manualDiscount));
            }
            $printer->setEmphasis(true);
            $printer->text(sprintf("%-38s %9.2f\n", 'Net Total:', $net));
            $printer->setEmphasis(false);

            if (($order->payment->payment_status ?? '') === 'paid') {
                $printer->text(
                    sprintf("%-38s %9.2f\n", 'Change Return:', $order->change_return ?? 0)
                );
            }

            /* PAYMENT */
            $printer->feed();
            printLine($printer);

            /* SRB POS + QR SECTION */
                if (! empty($order->srb_invoice_id) && ! empty($order->srb_qr_code_link)) {

                    $printer->feed();
                    $printer->setJustification(Printer::JUSTIFY_CENTER);
                    $srbLogoPath = __DIR__ . '/images/srb-logo-pos.png';

                        if (file_exists($srbLogoPath)) {
                            $logo = EscposImage::load($srbLogoPath, false);
                            $printer->setJustification(Printer::JUSTIFY_CENTER);
                            $printer->bitImage($logo);
                        }

                    $printer->qrCode(
                        $order->srb_invoice_id,
                        Printer::QR_ECLEVEL_L,
                        6
                    );

                    $printer->feed();

                    $printer->setEmphasis(true);
                    $printer->text('SRB Invoice #: ');
                    $printer->setEmphasis(false);
                    $printer->text($order->srb_invoice_id."\n");

                    printLine($printer);
                }

            /* FOOTER */
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            printLine($printer, '=');
            $printer->text("!!! FOR THE LOVE OF FOOD !!!\n");
            $printer->text("Powered by DoodlenDash\n");
            $printer->text("https://doodlendash.com\n");

          

            $printer->feed(2);  
            $printer->cut();
            $printer->close();

            // Close the window if it's the last print
            // if($count === $countprint) {
            //     if ($redirectUrl === null || $redirectUrl === "") {
            //         echo "<script>window.close();</script>";
            //         exit;
            //     }
            // }
            $totalPrints++;

        }

    } catch (Throwable $e) {
        error_log('Billrecipt print error: ' . $e->getMessage());
        continue;
    } finally {
        usleep(250000);
        if (!empty($lockFp)) {
            flock($lockFp, LOCK_UN);
            fclose($lockFp);
        }
    }
}

if ($redirectUrl === null || $redirectUrl === '') {
    echo '<script>window.close();</script>';
    exit;
}
