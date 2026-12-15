<?php
/**
 * Direkter Test der GO!-Schnittstelle mit den API-Klassen des Plugins, ohne plenty.
 *
 * Aufruf:
 *   GO_USER=... GO_PASS=... GO_VERSENDER=186554 php tools/go-testlauf.php [wsdl-url]
 *
 * Standard-URL ist die Testumgebung https://soap-test.general-overnight.com/ws/soap.wsdl.
 * Prüft: 1) WSDL laden, 2) Testsendung mit Status 3 anlegen, 3) Label in "Frachtbrief"
 * und "Routerlabel" leer, 4) Fehlerantworten (falsches Passwort, ungültige Daten,
 * Abholdatum in der Vergangenheit -> Entwurf).
 * Die Anfragen und Antworten landen in tools/out/ (nicht eingecheckt).
 *
 * Achtung: Nur gegen die Testumgebung laufen lassen, Schritt 2 legt eine Sendung an.
 */

namespace GoExpress\API;

// plenty-Hilfsfunktion nachbilden, damit die API-Klassen ohne plenty laufen
if (!function_exists('pluginApp')) {
    function pluginApp($class, array $args = [])
    {
        return new $class(...$args);
    }
}

spl_autoload_register(function ($class) {
    $prefix = 'GoExpress\\API\\';
    if (strpos($class, $prefix) === 0) {
        $file = __DIR__ . '/../src/API/' . substr($class, strlen($prefix)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

$wsdlUrl = $argv[1] ?? 'https://soap-test.general-overnight.com/ws/soap.wsdl';
$user = getenv('GO_USER') ?: '';
$pass = getenv('GO_PASS') ?: '';
$versender = getenv('GO_VERSENDER') ?: '';
if ($user === '' || $pass === '' || $versender === '') {
    fwrite(STDERR, "GO_USER, GO_PASS und GO_VERSENDER setzen.\n");
    exit(2);
}

$outDir = __DIR__ . '/out';
@mkdir($outDir, 0777, true);
$results = [];

function client(string $wsdlUrl, string $user, string $pass): GOWebService
{
    $options = [
        'wsdl' => ['DEMO' => $wsdlUrl],
        'login' => $user,
        'password' => $pass,
        'cache_wsdl' => WSDL_CACHE_NONE,
        'exceptions' => true,
    ];
    // SoapClient liest HTTPS_PROXY nicht selbst; hinter einem Proxy (z. B. Cloud-Umgebung) mitgeben.
    // Fuer das Laden der WSDL braucht der Stream die Anmeldung als Header, da er den Proxy-Weg nimmt.
    $proxy = getenv('HTTPS_PROXY') ?: getenv('https_proxy');
    if ($proxy && ($p = parse_url($proxy)) && isset($p['host'], $p['port'])) {
        $options['proxy_host'] = $p['host'];
        $options['proxy_port'] = (int)$p['port'];
        $ssl = [];
        foreach (['SSL_CERT_FILE', 'CURL_CA_BUNDLE'] as $env) {
            if (($ca = getenv($env)) && is_file($ca)) {
                $ssl['cafile'] = $ca;
                break;
            }
        }
        $options['stream_context'] = stream_context_create([
            'http' => [
                'proxy' => 'tcp://' . $p['host'] . ':' . $p['port'],
                'request_fulluri' => false,
                'header' => 'Authorization: Basic ' . base64_encode("$user:$pass"),
            ],
            'ssl' => $ssl,
        ]);
    }
    return new GOWebService($options, 'DEMO');
}

function save(string $outDir, string $name, ?GOWebService $ws): void
{
    if (!$ws) {
        return;
    }
    file_put_contents("$outDir/$name.request.xml", (string)$ws->__getLastRequest());
    file_put_contents(
        "$outDir/$name.response.xml",
        (string)$ws->__getLastResponseHeaders() . "\n" . (string)$ws->__getLastResponse()
    );
}

function nextWorkday(int $offset = 1): string
{
    $d = new \DateTime('now', new \DateTimeZone('Europe/Berlin'));
    $d->modify("+$offset day");
    while ((int)$d->format('N') >= 6) {
        $d->modify('+1 day');
    }
    return $d->format('d.m.Y');
}

function shipment(string $versender, string $datum, string $kundenreferenz, string $plz = '10117'): SendungsDaten
{
    $abhol = new Abholadresse('Grillrost.com Testabsender', 'Teststrasse', '1', 'DE', '10117', 'Berlin');
    $empf = new Empfaenger('Testempfaenger', 'Friedrichstrasse', '100', 'DE', $plz, 'Berlin', 'test@example.com');
    $pos = new SendungsPosition(1, 2.5, 'Testpaket');
    $abholdatum = new Abholdatum($datum, '15:00', '18:00');
    return new SendungsDaten($versender, $empf, $abhol, $abholdatum, $pos, $kundenreferenz, '', 'Testsendung bitte nicht abholen');
}

function fault(\SoapFault $f): array
{
    return [
        'faultcode' => $f->faultcode ?? null,
        'faultstring' => $f->getMessage(),
        'detail' => isset($f->detail) ? json_decode(json_encode($f->detail), true) : null,
    ];
}

// 1) WSDL
echo "1) WSDL laden: " . GOWebService::wsdlUrl($wsdlUrl) . "\n";
try {
    $ws = client($wsdlUrl, $user, $pass);
    $results['1_wsdl'] = ['ok' => true, 'functions' => $ws->__getFunctions()];
    file_put_contents("$outDir/functions.txt", implode("\n", $ws->__getFunctions()) . "\n\n" . implode("\n\n", $ws->__getTypes()));
} catch (\SoapFault $f) {
    $results['1_wsdl'] = ['ok' => false] + fault($f);
    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    exit(1);
}

// 2) + 3) Testsendung mit Status 3, Label abrufen
echo "2) Testsendung anlegen (Status " . Status::freigegeben . ")\n";
try {
    $res = $ws->GOWebService_SendungsErstellung(shipment($versender, nextWorkday(), 'TEST-' . date('YmdHis')));
    save($outDir, '2_sendung', $ws);
    $nr = $res->Sendung->SendungsnummerAX4 ?? null;
    $results['2_sendung'] = [
        'ok' => $nr !== null && stripos((string)$nr, 'draft') !== 0,
        'http' => explode("\n", (string)$ws->__getLastResponseHeaders())[0],
        'antwort' => json_decode(json_encode($res), true),
    ];
    if ($nr !== null) {
        echo "3) Label anfordern fuer $nr\n";
        $labels = $ws->GOWebService_PDFLabel(new PDFLabelAnfrage($nr));
        save($outDir, '3_label', $ws);
        $s = is_array($labels->Sendung ?? null) ? $labels->Sendung[0] : ($labels->Sendung ?? null);
        $fb = (string)($s->PDFs->Frachtbrief ?? '');
        $rl = (string)($s->PDFs->Routerlabel ?? '');
        $rz = (string)($s->PDFs->RouterlabelZebra ?? '');
        if ($fb !== '') {
            file_put_contents("$outDir/frachtbrief.pdf", $fb);
        }
        $results['3_label'] = [
            'Frachtbriefnummer' => $s->Frachtbriefnummer ?? null,
            'Frachtbrief_bytes' => strlen($fb),
            'Frachtbrief_ist_pdf' => strncmp($fb, '%PDF', 4) === 0,
            'Routerlabel_bytes' => strlen($rl),
            'RouterlabelZebra_bytes' => strlen($rz),
        ];
    }
} catch (\SoapFault $f) {
    save($outDir, '2_3_fehler', $ws);
    $results['2_3'] = ['ok' => false] + fault($f);
}

// 4) Fehlerfaelle
echo "4a) Falsches Passwort\n";
try {
    $bad = client($wsdlUrl, $user, $pass . 'x');
    $bad->GOWebService_SendungsErstellung(shipment($versender, nextWorkday(), 'TEST-PW'));
    save($outDir, '4a_passwort', $bad);
    $results['4a_passwort'] = ['ok' => false, 'hinweis' => 'kein Fehler erhalten'];
} catch (\SoapFault $f) {
    save($outDir, '4a_passwort', $bad ?? null);
    $results['4a_passwort'] = fault($f);
}

echo "4b) Ungueltige PLZ\n";
try {
    $res = $ws->GOWebService_SendungsErstellung(shipment($versender, nextWorkday(), 'TEST-PLZ', '00000'));
    save($outDir, '4b_plz', $ws);
    $results['4b_plz'] = ['kein_fault' => true, 'antwort' => json_decode(json_encode($res), true)];
} catch (\SoapFault $f) {
    save($outDir, '4b_plz', $ws);
    $results['4b_plz'] = fault($f);
}

echo "4c) Abholdatum in der Vergangenheit\n";
try {
    $res = $ws->GOWebService_SendungsErstellung(shipment($versender, '01.12.2026', 'TEST-VERGANGEN'));
    save($outDir, '4c_vergangen', $ws);
    $results['4c_vergangen'] = ['kein_fault' => true, 'antwort' => json_decode(json_encode($res), true)];
} catch (\SoapFault $f) {
    save($outDir, '4c_vergangen', $ws);
    $results['4c_vergangen'] = fault($f);
}

$json = json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
file_put_contents("$outDir/ergebnis.json", $json);
echo $json . "\n";
