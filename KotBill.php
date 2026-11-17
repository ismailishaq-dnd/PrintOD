<?php
require __DIR__ . '/vendor/autoload.php';

use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;

/* =========================
   HELPER FUNCTIONS
======================== */

function initPrinter($ip, $port = 9100)
{
    $connector = new NetworkPrintConnector($ip, $port);
    return new Printer($connector);
}

function line(Printer $printer, $char = '-', $len = 40)
{
    $printer->text(str_repeat($char, $len) . "\n");
}

/* =========================
   INPUT DATA
======================== */

$stationsJson = html_entity_decode($_POST['order'] ?? '');
if (!$stationsJson) die("❌ Missing stations data!");

$stationsData = json_decode($stationsJson);
if (!$stationsData) die("❌ Invalid JSON!");

$redirectUrl = "";

/* =========================
   LOOP STATIONS
======================== */

foreach ($stationsData as $stationData) {

    if (empty($stationData->station) || !is_object($stationData->station)) {
        continue;
    }

    $station = $stationData->station;
    $order   = $stationData->order;
    $items   = $stationData->items;
    $ip      = $stationData->ip;

    try {

        $printer = initPrinter($ip);

        /* HEADER - COMPACT */
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->setTextSize(2, 2);

        $stationName = strtoupper($station->s_name ?? 'UNKNOWN STATION');
        $printer->text("STATION: {$stationName}\n");

        $queue = $order->queue_number ?? '';
        if (!empty($queue)) {
            $printer->text("{$queue}\n");
        }

        $printer->setTextSize(1, 1);
        $printer->text("KITCHEN ORDER\n");
        $printer->setEmphasis(false);
        line($printer, '=');

        /* BASIC INFO */
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->text('Order#: ' . ($order->order_uid ?? '-') . "\n");
        $printer->text('Date  : ' . date('d M Y  h:i A', strtotime($order->created_at)) . "\n");

        $cashier = trim(($order->staff->first_name ?? '') . ' ' . ($order->staff->last_name ?? ''));
        $printer->text('Cashier: ' . ($cashier ?: 'N/A') . "\n");
        $printer->text('Type   : ' . strtoupper($order->order_type_label ?? 'TAKE AWAY') . "\n");

        /* ORDER NOTE */
        if (!empty($order->note)) {
            $printer->setEmphasis(true);
            $printer->text("Order Note:\n");
            $printer->setEmphasis(false);
            $printer->text(wordwrap($order->note, 38, "\n") . "\n");
        }

        line($printer);

        /* ITEMS HEADER */
        $printer->setEmphasis(true);
        $printer->text(sprintf("%-4s %-24s %-8s\n", 'Qty', 'Item', 'Size'));
        $printer->setEmphasis(false);
        line($printer);

        /* ITEMS LIST */
        foreach ($items as $item) {

            $name = strtoupper(
                ($item->product_variant->product->name ?? 'N/A') .
                ' (' . ($item->cat_name ?? '-') . ')'
            );

            $qty  = $item->quantity ?? 1;
            $size = strtoupper($item->product_variant->sizes->name ?? '-');

            $printer->text(
                sprintf("%-4s %-24s %-8s\n", $qty, substr($name, 0, 24), $size)
            );

            /* BOX SELECTIONS */
            if (!empty($item->box_selections)) {
                $boxItemsList = is_string($item->box_selections)
                    ? json_decode($item->box_selections, true)
                    : (array) $item->box_selections;

                if (!empty($boxItemsList)) {
                    foreach ($boxItemsList as $bItem) {
                        $bItem = (array) $bItem;
                        $bName = strtoupper($bItem['name'] ?? 'ITEM');
                        $bQty  = (int) ($bItem['quantity'] ?? 1);
                        $bVariant = !empty($bItem['variant']) ? ' (' . strtoupper($bItem['variant']) . ')' : '';
                        $printer->text("     > {$bQty}X " . wordwrap($bName . $bVariant, 30, "\n       ") . "\n");
                    }
                }
            }

            /* ADDONS */
            foreach (($item->addon_details ?? []) as $addon) {
                $printer->text('     + ' . strtoupper($addon->name) . "\n");
            }

            /* ITEM NOTES */
            if (!empty($item->notes)) {
                $printer->text(
                    '  * ' . wordwrap($item->notes, 38, "\n  ") . "\n"
                );
            }
        }

        line($printer);

        /* FOOTER */
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->text("*** KITCHEN COPY ***\n");
        $printer->setEmphasis(false);

        $printer->feed(1);
        $printer->cut();
        $printer->close();

    } catch (Exception $e) {
        die("❌ Print Error: " . $e->getMessage());
    }
}

/* =========================
   REDIRECT
======================== */
if ($redirectUrl === null || $redirectUrl === "") {
    echo "<script>window.close();</script>";
    exit;
}
