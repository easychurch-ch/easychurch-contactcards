<?php
declare(strict_types=1);

// Ziel der QR-Codes auf den Karten:  <Adresse>/welcome?cardnumber=2026-04-0016
// Zählt den Scan und leitet auf die Seite weiter, die im Verwaltungsbereich für diesen Kartentyp eingestellt ist
// (sonst Willkommensseite dieser App). Die Kartennummer steht im Link, aber nie in der Weiterleitung.
// Ältere Karten mit welcome/NN?cardnumber=… funktionieren weiter (welcome/NN.php).
require __DIR__ . '/welcome/_page.php';
