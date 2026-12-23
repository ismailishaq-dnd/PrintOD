<?php
require __DIR__ . '/vendor/autoload.php';

use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\EscposImage;

/* =====================
   HELPER FUNCTIONS
===================== */

function printLine(Printer $printer, $char = '-', $len = 40)
{
    $printer->text(str_repeat($char, $len) . "\n");
}

/* =====================
   INPUT
===================== */

$orderJson = html_entity_decode($_POST['data'] ?? '');
if (!$orderJson) die("No order data received!");

$order = json_decode($orderJson);
if (!$order) die("Invalid order data!");

$redirectUrl = "";
$port = 9100;

/* =====================
   PRINT
===================== */

$printers = $order->branch->ip;
if (!is_array($printers)) {
    $printers = [[
        'ip'   => $printers,
        'port' => $port ?? 9100
    ]];
}
$totalPrints = 0;
$totalPrinters = count($printers);
// print_r($totalPrinters);
// exit;
foreach ($printers as $printerConfig) {
$tx=$order;
    try {

        $printer = new Printer(
            new NetworkPrintConnector(
                $printerConfig['ip'],
                $printerConfig['port'] ?? 9100
            )
        );

        /* LOGO */
       $logoPath = __DIR__ . '/images/logo_loop.png';

            if (file_exists($logoPath)) {
                $logo = EscposImage::load($logoPath, false);
                $printer->setJustification(Printer::JUSTIFY_CENTER);
                $printer->bitImage($logo);
            }

        /* HEADER */
        $printer->feed();
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->setTextSize(2,2);
        $printer->text("CASHOUT RECEIPT\n");
        $printer->setTextSize(1,1);
        $printer->setEmphasis(false);

        printLine($printer, '=');

        /* BRANCH INFO */
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->text(strtoupper($order->branch->name ?? 'N/A') . "\n");
        $printer->setEmphasis(false);

        $printer->text($tx->branch->address ?? '' . "\n");
        $printer->text('Ph: ' . ($tx->branch->phone ?? '') . "\n");

        printLine($printer);

        /* CASHOUT INFO */
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        date_default_timezone_set('Asia/Karachi');

        $date = date('d M Y h:i A', strtotime($tx->created_at ?? 'now'));

        
        $printer->text("Date: " . $date . "\n");
        $printer->text("Type: " . strtoupper($tx->type ?? '-') . "\n");
        $printer->text("Category: " . strtoupper($tx->category ?? '-') . "\n");

        printLine($printer);

        /*
        |--------------------------------------------------------------------------
        | CATEGORY BASED SECTION
        |--------------------------------------------------------------------------
        */

        if ($tx->category === 'ingredient') {

            $printer->setEmphasis(true);
            $printer->text("INGREDIENT DETAILS\n");
            $printer->setEmphasis(false);

            printLine($printer);

            // Agar multiple ingredients future mein ho
            if (!empty($tx->ingredients)) {
                $printer->text("Item: " . $tx->ingredients . "\n");
            } else {
                $printer->text("Item: N/A\n");
            }

        } else {

            $printer->setEmphasis(true);
            $printer->text("OTHER DETAILS\n");
            $printer->setEmphasis(false);

            printLine($printer);

            $printer->text("Item: " . ($tx->item_name ?? 'N/A') . "\n");
        }

        /* AMOUNT SECTION */
        printLine($printer);

        $printer->setJustification(Printer::JUSTIFY_RIGHT);
        $printer->setEmphasis(true);
        $printer->setUnderline(1);
        $printer->text("SUMMARY\n");
        $printer->setUnderline(false);
        $printer->setEmphasis(false);

        $printer->text(sprintf("%-25s %13.2f\n", 'Amount:', $tx->amount ?? 0));

        /* REMARKS */
        if (!empty($tx->remarks)) {
            printLine($printer);
            $printer->setJustification(Printer::JUSTIFY_LEFT);
            $printer->setEmphasis(true);
            $printer->text("Remarks:\n");
            $printer->setEmphasis(false);

            $printer->text(wordwrap($tx->remarks, 38, "\n") . "\n");
        }

        /* FOOTER */
        printLine($printer, '=');

        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text("Cashout Processed\n");
        $printer->text("!!! INTERNAL USE ONLY !!!\n");
        $printer->text("Powered by DoodlenDash\n");

        $printer->feed(2);
        $printer->cut();
        $printer->close();

    } catch (Exception $e) {
        echo json_encode([
            'status' => false,
            'message' => $e->getMessage()
        ]);
        exit;
    }
}
/*
|--------------------------------------------------------------------------
| CLOSE BROWSER AFTER ALL PRINTS
|--------------------------------------------------------------------------
*/

    echo "<script>window.close();</script>";


