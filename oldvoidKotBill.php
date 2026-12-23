<?php
require __DIR__ . '/vendor/autoload.php';

use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;

/* =========================
   COMMON VOID PRINT FUNCTION
========================= */
function printVoidKot($ip, $station, $order, $items, $voidReason)
{
    $port = 9100;

    try {
        $connector = new NetworkPrintConnector($ip, $port);
        $printer   = new Printer($connector);

        /* === HEADER (VOID) === */
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->setTextSize(2, 2);

        $printer->text("VOID KOT\n");
        $printer->setTextSize(1, 1);
        $printer->text(str_repeat('=', 40) . "\n");

        $stationName = strtoupper($station->s_name ?? 'UNKNOWN');
        $printer->text("STATION: {$stationName}\n");
        $printer->text(str_repeat('=', 40) . "\n\n");

        /* === QUEUE === */
        $printer->setTextSize(2, 2);
        $printer->text(" {$order->queue_number}\n");
        $printer->setTextSize(1, 1);
        $printer->text(str_repeat('-', 40) . "\n");

        /* === BASIC INFO === */
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->setEmphasis(false);

        $printer->text('Order# : ' . ($order->order_uid ?? '-') . "\n");
        $printer->text('Date   : ' . date('d M Y  h:i A', strtotime($order->created_at)) . "\n");
        $printer->text('Type   : ' . strtoupper($order->order_type_label ?? 'TAKE AWAY') . "\n");
        $printer->text(str_repeat('-', 40) . "\n");

        /* === VOID NOTICE === */
        $printer->setEmphasis(true);
        $printer->text("!!! VOID ITEMS !!!\n");
        $printer->setEmphasis(false);
        $printer->text(str_repeat('-', 40) . "\n");

        /* === ITEMS === */
        foreach ($items as $item) {

            $name = strtoupper($item->product_variant->product->name ?? 'N/A');
            $size = strtoupper($item->product_variant->sizes->name ?? '-');
            $qty  = $item->quantity ?? 1;

            $printer->setEmphasis(true);
            $printer->text("QTY {$qty}  {$name}\n");
            $printer->setEmphasis(false);
            $printer->text("    SIZE: {$size}\n");

            foreach ($item->addon_details ?? [] as $addon) {
                $printer->text("    - " . strtoupper($addon->name) . "\n");
            }

            if (!empty($voidReason)) {
                $printer->text(
                    "    Reason: " .
                    wordwrap($voidReason, 32, "\n    ") . "\n"
                );
            }

            $printer->text(str_repeat('-', 40) . "\n");
        }

        /* === FOOTER === */
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->text("!!! DO NOT PREPARE !!!\n");
        $printer->text("*** VOID KITCHEN COPY ***\n");
        $printer->setEmphasis(false);

        $printer->feed(2);
        $printer->cut();
        $printer->close();

    } catch (Exception $e) {
        die("❌ VOID PRINT ERROR: " . $e->getMessage());
    }
}

/* =========================
   INPUT
========================= */

$stationsJson = html_entity_decode($_POST['order'] ?? '');
if (!$stationsJson) die("❌ Missing stations data!");

$stationsData = json_decode($stationsJson);
if (!$stationsData) die("❌ Invalid JSON!");

/* =========================
   LOOP STATIONS (SAME FLOW)
========================= */

foreach ($stationsData as $stationData) {

    if (empty($stationData->station) || !is_object($stationData->station)) {
        continue;
    }

    $station     = $stationData->station;
    $order       = $stationData->order;
    $items       = $stationData->items;
    $ip          = $order->branch->ip ?? '';
    $stationIp   = $stationData->stationIp ?? '';
    $voidReason  = $stationData->void_reason ?? '';

    // 1️⃣ Print on main station IP
    // if (!empty($ip)) {
    //     printVoidKot($ip, $station, $order, $items, $voidReason);
    // }

    // 2️⃣ Print on secondary station IP
    if (!empty($stationIp)) {
        printVoidKot($stationIp, $station, $order, $items, $voidReason);
    }
}
   echo "<script>window.close();</script>";
        exit;
