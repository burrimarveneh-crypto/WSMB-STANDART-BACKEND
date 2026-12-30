<?php $logo = bild_finden(einstellung('logo')) ?>
<header class="kopf">
    <a href="/"><?= $logo ? bild_html(['alt' => einstellung('firmenname')] + $logo, 'klein', 'logo') : e(einstellung('firmenname')) ?></a>
    <nav aria-label="Hauptmenü">
        <a href="/"<?= menue_aktiv('startseite') ?>>Startseite</a>
        <a href="/ueber-uns"<?= menue_aktiv('ueber-uns') ?>>Über uns</a>
        <a href="/neuigkeiten"<?= menue_aktiv('neuigkeiten') ?>>Neuigkeiten</a>
        <a href="/downloads"<?= menue_aktiv('downloads') ?>>Downloads</a>
        <a href="/termine"<?= menue_aktiv('termine') ?>>Termine</a>
<?php if (kundenbereich_aktiv()): ?>
        <a href="/kundenbereich"<?= menue_aktiv('kundenbereich') ?>>Kundenbereich</a>
<?php endif; ?>
        <a href="/kontakt"<?= menue_aktiv('kontakt') ?>>Kontakt</a>
    </nav>
</header>
