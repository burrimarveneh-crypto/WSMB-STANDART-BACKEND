<footer class="fuss">
    <p>© <?= date('Y') ?> <?= e(einstellung('firmenname')) ?></p>
    <nav aria-label="Rechtliches">
        <a href="/impressum"<?= menue_aktiv('impressum') ?>>Impressum</a>
        <a href="/datenschutz"<?= menue_aktiv('datenschutz') ?>>Datenschutz</a>
        <?= cookie_link() ?>

    </nav>
</footer>
<?= cookie_banner() ?>

