<?php

require __DIR__.'/vendor/autoload.php';

use Mike42\Escpos\EscposImage;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\Printer;

/* =====================
   HELPER FUNCTIONS
===================== */

function printLine(Printer $printer, $char = '-', $len = 40)
{
    $printer->text(str_repeat($char, $len)."\n");
}


/* =====================
   INPUT
===================== */

$orderJson = html_entity_decode($_POST['transfer_data'] ?? '');

if (! $orderJson) {
    exit('No transfer data received!');
}

$order = json_decode($orderJson);
if (! $order) {
    exit('Invalid transfer data!');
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

foreach ($printers as $printerConfig) {
    $tx = $order;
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
        $printer->setTextSize(2, 2);
        $printer->text("TRANSFER RECEIPT\n");
        $printer->setTextSize(1, 1);
        $printer->setEmphasis(false);

        printLine($printer, '=');

        /* BRANCH INFO */
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->text(strtoupper($order->branch->name ?? 'N/A')."\n");
        $printer->setEmphasis(false);

        $printer->text($tx->branch->address ?? ''."\n");
        $printer->text('Ph: '.($tx->branch->phone ?? '')."\n");

        printLine($printer);

        /* CASHOUT INFO */
        $printer->setJustification(Printer::JUSTIFY_LEFT);

        $date = date('d M Y h:i A', strtotime($tx->created_at ?? 'now'));

   

        /*
        |--------------------------------------------------------------------------
        | CATEGORY BASED SECTION
        |--------------------------------------------------------------------------
        */

        // Display ingredient transfer details in your desired format

        $printer->setJustification(Printer::JUSTIFY_LEFT);

        // Ingredient Name
        $printer->text('Ingredient: '.$order->ingredient->ing_name."\n");

        // From Branch Name
        $printer->text('From Branch: '.$order->from_branch->name."\n");  // Use 'from_branch' property

        // To Branch Name
        $printer->text('To Branch: '.$order->to_branch->name."\n");  // Use 'to_branch' property

        // Quantity
        $printer->text('Quantity: '.$order->quantity."\n");

        // Date of Transfer
        $createdAt = new DateTime($order->created_at);  // Convert to DateTime object
        $printer->text('Date: '.$createdAt->format('d M Y')."\n");  // Format the date to 'd M Y'

        printLine($printer);  // Add a line after the transfer details

        /* AMOUNT SECTION */
        printLine($printer);

     

        /* REMARKS */
        if (! empty($tx->remarks)) {
            printLine($printer);
            $printer->setJustification(Printer::JUSTIFY_LEFT);
            $printer->setEmphasis(true);
            $printer->text("Remarks:\n");
            $printer->setEmphasis(false);

            $printer->text(wordwrap($tx->remarks, 38, "\n")."\n");
        }

        /* FOOTER */
        printLine($printer, '=');

        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text("Transfer Processed\n");
        $printer->text("!!! INTERNAL USE ONLY !!!\n");
        $printer->text("Powered by DoodlenDash\n");

        $printer->feed(2);
        $printer->cut();
        $printer->close();

    } catch (Exception $e) {
        echo json_encode([
            'status' => false,
            'message' => $e->getMessage(),
        ]);
        exit;
    }
}

/*
|--------------------------------------------------------------------------
| CLOSE BROWSER AFTER ALL PRINTS
|--------------------------------------------------------------------------
*/

echo '<script>window.close();</script>';
