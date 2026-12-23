<?php

require __DIR__ . '/vendor/autoload.php';

use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\Printer;

/* ==========================================================================
   HELPER FORMATTING FUNCTIONS (80mm Thermal = 48 Columns standard)
   ========================================================================== */

function printLine(Printer $printer, $char = '-', $len = 48)
{
    $printer->text(str_repeat($char, $len) . "\n");
}

function printRow(Printer $printer, $col1, $col2, $col1_width = 32, $col2_width = 16)
{
    $col1 = (string) $col1;
    $col2 = (string) $col2;
    $left = mb_strimwidth($col1, 0, $col1_width, '');
    $right = mb_strimwidth($col2, 0, $col2_width, '');
    $printer->text(sprintf("%-{$col1_width}s%{$col2_width}s\n", $left, $right));
}

function wrapText($text, $width = 44)
{
    $text = trim((string) $text);
    if ($text === '') {
        return [''];
    }
    $words = preg_split('/\s+/', $text);
    $lines = [];
    $current = '';
    foreach ($words as $word) {
        $candidate = $current === '' ? $word : $current . ' ' . $word;
        if (mb_strlen($candidate) > $width && $current !== '') {
            $lines[] = $current;
            $current = $word;
        } else {
            $current = $candidate;
        }
    }
    if ($current !== '') {
        $lines[] = $current;
    }
    return $lines;
}

/* ==========================================================================
   INPUT HANDLING
   ========================================================================== */

$dataJson = html_entity_decode($_POST['report_data'] ?? '');
if (!$dataJson) {
    die("No report data received!");
}
$report = json_decode($dataJson);
if (!$report) {
    die("Invalid report JSON!");
}

/* ==========================================================================
   PRINTER RESOLUTION
   ========================================================================== */

$printers = $report->branch->ip ?? $report->branch->printers ?? [];
if (!is_array($printers)) {
    $printers = [[
        'ip'   => $printers,
        'port' => 9100,
    ]];
}

if (empty($printers)) {
    die("No counter printer IP configured for branch!");
}

/* ==========================================================================
   PRINTING PROCESS
   ========================================================================== */

foreach ($printers as $pInfo) {
    $ip = is_object($pInfo) ? ($pInfo->ip ?? '') : (is_array($pInfo) ? ($pInfo['ip'] ?? '') : (string)$pInfo);
    $port = is_object($pInfo) ? ($pInfo->port ?? 9100) : (is_array($pInfo) ? ($pInfo['port'] ?? 9100) : 9100);

    if (empty($ip)) continue;

    try {
        $connector = new NetworkPrintConnector($ip, $port, 3);
        $printer = new Printer($connector);

        // Header
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->selectPrintMode(Printer::MODE_DOUBLE_WIDTH | Printer::MODE_EMPHASIZED);
        $printer->text(($report->branch_name ?? "OD PAKISTAN") . "\n");
        $printer->selectPrintMode();

        $printer->setEmphasis(true);
        $printer->text(($report->title ?? "FLAVOR WISE REPORT") . "\n");
        $printer->setEmphasis(false);

        $printer->setJustification(Printer::JUSTIFY_LEFT);
        printLine($printer, '=');

        printRow($printer, "Branch: " . ($report->branch_name ?? 'N/A'), "");
        printRow($printer, "Period: " . ($report->period ?? 'N/A'), "");
        printRow($printer, "Printed: " . ($report->printed_at ?? date('d-M-Y h:i A')), "");
        printLine($printer, '=');

        // Item Wise Quantities
        $printer->setEmphasis(true);
        $printer->text("ITEM WISE QUANTITY REPORT\n");
        $printer->setEmphasis(false);
        printLine($printer, '-');

        if (!empty($report->items)) {
            foreach ($report->items as $item) {
                $qty = (int) ($item->qty ?? 0);
                $itemName = strtoupper($item->item ?? 'Unknown');
                $flavor = strtoupper($item->flavor ?? '');
                $label = $flavor !== '' && $flavor !== 'STANDARD'
                    ? $itemName . ' - ' . $flavor
                    : $itemName;

                // Print "13x ITEM NAME" wrapped to 44 cols
                $firstPrefix = sprintf("%3dx ", $qty);
                $lines = wrapText($label, 44 - strlen($firstPrefix));
                if (empty($lines)) {
                    $lines = [''];
                }
                $printer->text($firstPrefix . $lines[0] . "\n");
                for ($i = 1; $i < count($lines); $i++) {
                    $printer->text(str_repeat(' ', strlen($firstPrefix)) . $lines[$i] . "\n");
                }
                printLine($printer, '.');
            }
        } else {
            $printer->text("  No items sold for this period.\n");
            printLine($printer, '-');
        }

        // Totals
        printLine($printer, '=');
        $printer->setEmphasis(true);
        printRow($printer, "TOTAL ITEMS:", (string)($report->totals->items ?? 0));
        printRow($printer, "TOTAL QUANTITY:", (string)($report->totals->quantity ?? 0));
        $printer->setEmphasis(false);

        printLine($printer, '=');
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text("\n*** END OF REPORT ***\n\n");
        $printer->cut();
        $printer->close();

    } catch (Exception $e) {
        error_log("Flavor Report Printer Error: " . $e->getMessage());
    }
}

echo json_encode(['status' => true, 'message' => 'Flavor wise report sent to printer.']);
