<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/hilfe.php';
admin_starten();
anmeldung_verlangen();

$seite = is_string($_GET['seite'] ?? null) ? $_GET['seite'] : '';

// Das Fragezeichen holt nur den Inhalt für sein Fenster. Ohne JavaScript öffnet sich die ganze Seite.
if (isset($_GET['fenster'])) {
    hilfe_ausgeben($seite);
    exit;
}
admin_kopf('Hilfe');
?>
<section class="karte" data-hilfe>
<?php hilfe_ausgeben($seite); ?>
</section>
<?php admin_fuss();
