-- Hochladen und Herunterladen im Backend sind jetzt eigene Rechte. Wer schon etwas sehen durfte, behält beides.
UPDATE benutzer SET rechte = rechte || ',hochladen,herunterladen' WHERE rolle = 'redakteur' AND rechte <> '';
UPDATE einstellungen SET wert = wert || ',hochladen,herunterladen' WHERE schluessel = 'rechte_redakteur' AND wert <> '';
