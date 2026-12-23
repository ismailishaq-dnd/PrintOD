<?php

require __DIR__ . '/vendor/autoload.php';

use Mike42\Escpos\EscposImage;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\Printer;

function printLine(Printer $printer, $char = '-', $len = 48)
{
    $printer->text(str_repeat($char, $len) . "\n");
}

$raw = html_entity_decode($_POST['order'] ?? $_POST['report_data'] ?? '');
if (! $raw) {
    exit('No report data received!');
}

$data = json_decode($raw);
if (! $data) {
    exit('Invalid report data!');
}

$printers = $data->branch->ip ?? [];
if (! is_array($printers)) {
    $printers = [['ip' => $printers, 'port' => 9100]];
}

foreach ($printers as $printerConfig) {
    $ip = is_object($printerConfig) ? ($printerConfig->ip ?? '') : ($printerConfig['ip'] ?? '');
    $port = is_object($printerConfig) ? ($printerConfig->port ?? 9100) : ($printerConfig['port'] ?? 9100);
    if (! $ip) {
        continue;
    }

    try {
        $printer = new Printer(new NetworkPrintConnector($ip, $port));

        $logoPath = __DIR__ . '/images/logo_loop.png';
        if (file_exists($logoPath)) {
            $logo = EscposImage::load($logoPath, false);
            $printer->feed(1);
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->bitImage($logo);
        }

        $printer->feed();
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->setTextSize(2, 1);
        $printer->text(strtoupper($data->title ?? 'POS REPORT') . "\n");
        $printer->setTextSize(1, 1);
        $printer->setEmphasis(false);
        printLine($printer, '=');

        if (! empty($data->branch->name)) {
            $printer->setEmphasis(true);
            $printer->setTextSize(2, 1);
            $printer->text(strtoupper($data->branch->name) . "\n");
            $printer->setTextSize(1, 1);
            $printer->setEmphasis(false);
            $printer->feed(1);
        }
        if (! empty($data->branch->address)) {
            $printer->text($data->branch->address . "\n");
        }
        if (! empty($data->branch->phone)) {
            $printer->text('Ph: ' . $data->branch->phone . "\n");
        }
        printLine($printer);

        $printer->setJustification(Printer::JUSTIFY_LEFT);
        date_default_timezone_set('Asia/Karachi');
        $printer->text('Printed: ' . date('d M Y h:i A') . "\n");
        if (! empty($data->date_range)) {
            $printer->text('Period : ' . $data->date_range . "\n");
        }
        printLine($printer);

        $headers = $data->headers ?? [];
        if (! empty($headers)) {
            $printer->setEmphasis(true);
            $colCount = count($headers);
            if ($colCount === 2) {
                $printer->text(sprintf("%-32s %15s\n", substr($headers[0], 0, 32), substr($headers[1], 0, 15)));
            } elseif ($colCount === 3) {
                $printer->text(sprintf("%-22s %8s %16s\n", substr($headers[0], 0, 22), substr($headers[1], 0, 8), substr($headers[2], 0, 16)));
            } elseif ($colCount >= 4) {
                $printer->text(sprintf("%-18s %6s %10s %11s\n", substr($headers[0], 0, 18), substr($headers[1], 0, 6), substr($headers[2], 0, 10), substr($headers[3], 0, 11)));
            }
            $printer->setEmphasis(false);
            printLine($printer);
        }

        foreach (($data->rows ?? []) as $row) {
            if (is_array($row)) {
                $c = count($row);
                if ($c === 2) {
                    $lines = explode("\n", wordwrap((string) $row[0], 32, "\n", true));
                    $printer->text(sprintf("%-32s %15s\n", $lines[0], substr((string) $row[1], 0, 15)));
                    for ($i = 1; $i < count($lines); $i++) {
                        $printer->text($lines[$i] . "\n");
                    }
                } elseif ($c === 3) {
                    $lines = explode("\n", wordwrap((string) $row[0], 22, "\n", true));
                    $printer->text(sprintf("%-22s %8s %16s\n", $lines[0], substr((string) $row[1], 0, 8), substr((string) $row[2], 0, 16)));
                    for ($i = 1; $i < count($lines); $i++) {
                        $printer->text($lines[$i] . "\n");
                    }
                } elseif ($c >= 4) {
                    $lines = explode("\n", wordwrap((string) $row[0], 18, "\n", true));
                    $printer->text(sprintf("%-18s %6s %10s %11s\n", $lines[0], substr((string) $row[1], 0, 6), substr((string) $row[2], 0, 10), substr((string) $row[3], 0, 11)));
                    for ($i = 1; $i < count($lines); $i++) {
                        $printer->text($lines[$i] . "\n");
                    }
                }
            } else {
                $label = (string) ($row->label ?? '');
                $value = (string) ($row->value ?? '');
                $lines = explode("\n", wordwrap($label, 32, "\n", true));
                $printer->text(sprintf("%-32s %15s\n", $lines[0], $value));
                for ($i = 1; $i < count($lines); $i++) {
                    $printer->text($lines[$i] . "\n");
                }
            }
        }

        printLine($printer, '=');
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->text("Powered by DoodlerDash\n");
        $printer->feed(2);
        $printer->cut();
        $printer->close();
    } catch (Exception $e) {
        exit('Print Error: ' . $e->getMessage());
    }
}
