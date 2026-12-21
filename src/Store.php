<?php
declare(strict_types=1);

// Datenbank (SQLite), Kartennummern, Prüfziffer, Geheimcode und cardgeneration.log.
final class Store
{
    private PDO $db;
    private string $secret;

    public function __construct(private readonly string $dir)
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Datenordner kann nicht angelegt werden: $dir");
        }
        $this->db = new PDO('sqlite:' . $dir . '/contactcards.sqlite', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->db->exec('PRAGMA busy_timeout = 5000');
        $this->db->exec('PRAGMA journal_mode = WAL');
        $this->migrate();

        $keyFile = $dir . '/secret.key';
        if (!is_file($keyFile) && ($handle = @fopen($keyFile, 'x')) !== false) {
            fwrite($handle, bin2hex(random_bytes(32)));
            fclose($handle);
        }
        $this->secret = trim((string) file_get_contents($keyFile));
        if (strlen($this->secret) < 32) {
            throw new RuntimeException('Geheimschlüssel fehlt oder ist beschädigt: ' . $keyFile);
        }
    }

    // Aktuelle Version des Datenbankschemas (siehe migrate)
    public const SCHEMA = 4;

    // Versioniertes Schema (PRAGMA user_version). Nur vorwärts: Schritte nie ändern, nur neue anhängen.
    // Der erste Schritt nutzt IF NOT EXISTS, damit bestehende Datenbanken ohne Version ihn unverändert durchlaufen.
    private function migrate(): void
    {
        $steps = [
            1 => [
                'CREATE TABLE IF NOT EXISTS counters (year INTEGER, design TEXT, last INTEGER NOT NULL, PRIMARY KEY (year, design))',
                'CREATE TABLE IF NOT EXISTS jobs (id INTEGER PRIMARY KEY, username TEXT NOT NULL, created_at TEXT NOT NULL, downloads INTEGER NOT NULL DEFAULT 0)',
                'CREATE TABLE IF NOT EXISTS cards (number TEXT PRIMARY KEY, job_id INTEGER NOT NULL REFERENCES jobs(id), design TEXT NOT NULL, redeemed_at TEXT)',
                'CREATE TABLE IF NOT EXISTS scans (id INTEGER PRIMARY KEY, number TEXT NOT NULL, kind TEXT NOT NULL, at TEXT NOT NULL)',
                'CREATE TABLE IF NOT EXISTS login_tries (address TEXT NOT NULL, at INTEGER NOT NULL)',
                'CREATE TABLE IF NOT EXISTS settings (name TEXT PRIMARY KEY, value TEXT NOT NULL)',
                'CREATE TABLE IF NOT EXISTS designs (id TEXT PRIMARY KEY, data TEXT NOT NULL)',
            ],
            // Benutzer-ID aus dem Portal; ältere Aufträge haben keine
            2 => ['ALTER TABLE jobs ADD COLUMN user_id TEXT', 'CREATE INDEX IF NOT EXISTS jobs_user ON jobs (user_id)'],
            // Bereits verwendete Start-Tickets (Schutz gegen Wiederholung)
            3 => ['CREATE TABLE IF NOT EXISTS ticket_uses (jti TEXT PRIMARY KEY, exp INTEGER NOT NULL)'],
            // Ausdrucke auf einem Drucker im Netz: für die Warteschlange der eigenen Aufträge
            4 => ['CREATE TABLE IF NOT EXISTS printouts (id INTEGER PRIMARY KEY, job_id INTEGER NOT NULL REFERENCES jobs(id), printer_id TEXT NOT NULL,
                printer_name TEXT NOT NULL, printer_job INTEGER, actor TEXT NOT NULL, at TEXT NOT NULL, done_at TEXT,
                notified_at TEXT, notified_to TEXT)', 'CREATE INDEX IF NOT EXISTS printouts_job ON printouts (job_id)'],
        ];
        if ($this->schemaVersion() >= self::SCHEMA) {
            return;
        }
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            // Nach dem Sperren nochmals lesen: Eine parallele Anfrage kann schon migriert haben
            $version = $this->schemaVersion();
            foreach ($steps as $number => $statements) {
                if ($number > $version) {
                    foreach ($statements as $statement) {
                        $this->db->exec($statement);
                    }
                }
            }
            $this->db->exec('PRAGMA user_version = ' . self::SCHEMA);
            $this->db->exec('COMMIT');
        } catch (Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    public function schemaVersion(): int
    {
        return (int) $this->db->query('PRAGMA user_version')->fetchColumn();
    }

    // Merkt sich ein Start-Ticket. false, wenn es schon verwendet wurde.
    public function useTicket(string $jti, int $exp): bool
    {
        $this->db->prepare('DELETE FROM ticket_uses WHERE exp < ?')->execute([time() - 3600]);
        $statement = $this->db->prepare('INSERT OR IGNORE INTO ticket_uses (jti, exp) VALUES (?, ?)');
        $statement->execute([$jti, $exp]);
        return $statement->rowCount() === 1;
    }

    // Legt einen Auftrag an und vergibt die Nummern in einer Transaktion.
    // $quantities: ['01' => 2, '02' => 2]
    public function createJob(string $username, array $quantities, ?int $year = null, ?string $userId = null): int
    {
        $year ??= (int) date('Y');
        $now = date('c');
        $log = [];
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $this->db->prepare('INSERT INTO jobs (username, created_at, user_id) VALUES (?, ?, ?)')->execute([$username, $now, $userId]);
            $jobId = (int) $this->db->lastInsertId();
            $count = $this->db->prepare('INSERT INTO counters (year, design, last) VALUES (?, ?, 1)
                ON CONFLICT (year, design) DO UPDATE SET last = last + 1');
            $read = $this->db->prepare('SELECT last FROM counters WHERE year = ? AND design = ?');
            $card = $this->db->prepare('INSERT INTO cards (number, job_id, design) VALUES (?, ?, ?)');
            foreach ($quantities as $design => $quantity) {
                $design = str_pad((string) $design, 2, '0', STR_PAD_LEFT);
                for ($i = 0; $i < $quantity; $i++) {
                    $count->execute([$year, $design]);
                    $read->execute([$year, $design]);
                    $number = sprintf('%04d-%s-%04d', $year, $design, (int) $read->fetchColumn());
                    $read->closeCursor();
                    $card->execute([$number, $jobId, $design]);
                    $log[] = [$now, 'GENERATE', $username, "job=$jobId", $number];
                }
            }
            $this->log($log);
            $this->db->exec('COMMIT');
        } catch (Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
        return $jobId;
    }

    private function log(array $lines): void
    {
        $text = implode('', array_map(static fn (array $l): string => implode("\t", $l) . "\n", $lines));
        if (file_put_contents($this->dir . '/cardgeneration.log', $text, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('cardgeneration.log kann nicht geschrieben werden');
        }
    }

    public function job(int $id): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM jobs WHERE id = ?');
        $statement->execute([$id]);
        $job = $statement->fetch();
        if (!$job) {
            return null;
        }
        $statement = $this->db->prepare('SELECT number, design, redeemed_at FROM cards WHERE job_id = ? ORDER BY design, number');
        $statement->execute([$id]);
        $job['cards'] = $statement->fetchAll();
        return $job;
    }

    public function jobsOf(string $username): array
    {
        $statement = $this->db->prepare('SELECT j.*, COUNT(c.number) AS amount, MIN(c.number) AS first, MAX(c.number) AS last
            FROM jobs j JOIN cards c ON c.job_id = j.id WHERE j.username = ? GROUP BY j.id ORDER BY j.id DESC LIMIT 50');
        $statement->execute([$username]);
        return $statement->fetchAll();
    }

    public function jobsOfUser(string $userId): array
    {
        $statement = $this->db->prepare('SELECT j.*, COUNT(c.number) AS amount, MIN(c.number) AS first, MAX(c.number) AS last
            FROM jobs j JOIN cards c ON c.job_id = j.id WHERE j.user_id = ? GROUP BY j.id ORDER BY j.id DESC LIMIT 50');
        $statement->execute([$userId]);
        return $statement->fetchAll();
    }

    // Zählt Herunterladen und Drucken auf dem Netzwerkdrucker ($kind 'PRINT') gleich: beides gibt die Karten heraus
    public function registerDownload(int $jobId, string $username, string $kind = 'DOWNLOAD'): void
    {
        $statement = $this->db->prepare('UPDATE jobs SET downloads = downloads + 1 WHERE id = ?');
        $statement->execute([$jobId]);
        $job = $this->job($jobId);
        $this->log([[date('c'), $job['downloads'] > 1 ? ($kind === 'PRINT' ? 'REPRINT_PRINTER' : 'REPRINT') : $kind, $username, "job=$jobId", count($job['cards']) . ' Karten']]);
    }

    public function addPrintout(int $jobId, string $printerId, string $printerName, ?int $printerJob, string $actor): void
    {
        $this->db->prepare('INSERT INTO printouts (job_id, printer_id, printer_name, printer_job, actor, at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$jobId, $printerId, $printerName, $printerJob, $actor, date('c')]);
    }

    // Ausdrucke, die laut letzter Abfrage noch im Drucker liegen (höchstens 14 Tage alt)
    public function pendingPrintouts(): array
    {
        $statement = $this->db->prepare('SELECT p.*, j.username, (SELECT COUNT(*) FROM cards c WHERE c.job_id = p.job_id) AS amount
            FROM printouts p JOIN jobs j ON j.id = p.job_id WHERE p.done_at IS NULL AND p.at >= ? ORDER BY p.id');
        $statement->execute([date('c', time() - 14 * 86400)]);
        return $statement->fetchAll();
    }

    // Wer zuletzt benachrichtigt wurde (Namen, für die Anzeige beim Benutzer)
    public function markPrintoutsNotified(array $ids, string $names): void
    {
        $statement = $this->db->prepare('UPDATE printouts SET notified_at = ?, notified_to = ? WHERE id = ?');
        foreach ($ids as $id) {
            $statement->execute([date('c'), $names, (int) $id]);
        }
    }

    public function markPrintoutDone(int $id): void
    {
        $this->db->prepare('UPDATE printouts SET done_at = ? WHERE id = ? AND done_at IS NULL')->execute([date('c'), $id]);
    }

    // Die letzten Ausdrucke dieser Aufträge, neueste zuerst
    public function printoutsOf(array $jobIds, int $limit = 30): array
    {
        $jobIds = array_values(array_map('intval', $jobIds));
        if ($jobIds === []) {
            return [];
        }
        $statement = $this->db->prepare('SELECT p.*, (SELECT COUNT(*) FROM cards c WHERE c.job_id = p.job_id) AS amount FROM printouts p
            WHERE p.job_id IN (' . implode(',', array_fill(0, count($jobIds), '?')) . ') ORDER BY p.id DESC LIMIT ' . max(1, $limit));
        $statement->execute($jobIds);
        return $statement->fetchAll();
    }

    public function card(string $number): ?array
    {
        $statement = $this->db->prepare('SELECT number, design, redeemed_at FROM cards WHERE number = ?');
        $statement->execute([$number]);
        return $statement->fetch() ?: null;
    }

    public function setting(string $name): ?array
    {
        $statement = $this->db->prepare('SELECT value FROM settings WHERE name = ?');
        $statement->execute([$name]);
        $value = $statement->fetchColumn();
        return $value === false ? null : json_decode((string) $value, true, 16, JSON_THROW_ON_ERROR);
    }

    public function deleteSetting(string $name): void
    {
        $this->db->prepare('DELETE FROM settings WHERE name = ?')->execute([$name]);
        $this->log([[date('c'), 'EDIT', 'admin', $name . ' zurückgesetzt']]);
    }

    public function saveSetting(string $name, array $value): void
    {
        $this->db->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON CONFLICT (name) DO UPDATE SET value = excluded.value')
            ->execute([$name, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        $this->log([[date('c'), 'EDIT', 'admin', $name]]);
    }

    // In der Verwaltung geänderte oder neue Karten: Nummer => Felder
    public function savedDesigns(): array
    {
        $designs = [];
        foreach ($this->db->query('SELECT id, data FROM designs') as $row) {
            $designs[$row['id']] = json_decode($row['data'], true, 16, JSON_THROW_ON_ERROR);
        }
        return $designs;
    }

    public function saveDesign(string $id, array $data): void
    {
        $this->db->prepare('INSERT INTO designs (id, data) VALUES (?, ?) ON CONFLICT (id) DO UPDATE SET data = excluded.data')
            ->execute([$id, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        $this->log([[date('c'), 'EDIT', 'admin', 'design=' . $id]]);
    }

    // Karte mit Herkunft, für die Admin-Ansicht
    public function cardDetails(string $number): ?array
    {
        $statement = $this->db->prepare('SELECT c.number, c.design, c.redeemed_at, j.username, j.created_at
            FROM cards c JOIN jobs j ON j.id = c.job_id WHERE c.number = ?');
        $statement->execute([$number]);
        return $statement->fetch() ?: null;
    }

    // Löst ein, falls noch offen und nicht abgelaufen. false = nichts geändert.
    public function redeem(string $number, string $by): bool
    {
        if (date('Y-m-d') > self::validUntil($number)) {
            return false;
        }
        $statement = $this->db->prepare('UPDATE cards SET redeemed_at = ? WHERE number = ? AND redeemed_at IS NULL');
        $statement->execute([date('c'), $number]);
        if ($statement->rowCount() !== 1) {
            return false;
        }
        $this->log([[date('c'), 'REDEEM', $by, $number]]);
        return true;
    }

    public function undoRedeem(string $number, string $by): bool
    {
        $statement = $this->db->prepare('UPDATE cards SET redeemed_at = NULL WHERE number = ? AND redeemed_at IS NOT NULL');
        $statement->execute([$number]);
        if ($statement->rowCount() !== 1) {
            return false;
        }
        $this->log([[date('c'), 'UNDO-REDEEM', $by, $number]]);
        return true;
    }

    public function recentRedemptions(): array
    {
        return $this->db->query('SELECT number, design, redeemed_at FROM cards WHERE redeemed_at IS NOT NULL
            ORDER BY redeemed_at DESC LIMIT 20')->fetchAll();
    }

    // Erzeugt und eingelöst je Design
    public function statistics(): array
    {
        return $this->db->query('SELECT design, COUNT(*) AS generated, COUNT(redeemed_at) AS redeemed
            FROM cards GROUP BY design ORDER BY design')->fetchAll();
    }

    public function allowLoginTry(string $address, int $seconds, int $perAddress, int $total): bool
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $this->db->prepare('DELETE FROM login_tries WHERE at < ?')->execute([time() - $seconds]);
            $statement = $this->db->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(address = ?), 0) AS own FROM login_tries');
            $statement->execute([$address]);
            $count = $statement->fetch();
            $allowed = $count['own'] < $perAddress && $count['total'] < $total;
            if ($allowed) {
                $this->db->prepare('INSERT INTO login_tries (address, at) VALUES (?, ?)')->execute([$address, time()]);
            }
            $this->db->exec('COMMIT');
        } catch (Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
        return $allowed;
    }

    public function clearLoginTries(string $address): void
    {
        $this->db->prepare('DELETE FROM login_tries WHERE address = ?')->execute([$address]);
    }

    public function registerScan(string $number, string $kind): void
    {
        $this->db->prepare('INSERT INTO scans (number, kind, at) VALUES (?, ?, ?)')->execute([$number, $kind, date('c')]);
    }

    // Zahlen je Kartentyp: erzeugte Karten, Scans der Willkommensseite (gesamt und je Karte einmal), eingelöste Gutscheine.
    public function scanStatistics(): array
    {
        $rows = [];
        foreach ($this->db->query('SELECT design, COUNT(*) AS cards, COUNT(redeemed_at) AS redeemed FROM cards GROUP BY design') as $r) {
            $rows[$r['design']] = ['cards' => (int) $r['cards'], 'redeemed' => (int) $r['redeemed'], 'scans' => 0, 'scanned' => 0, 'last' => null];
        }
        $scans = 'SELECT c.design, COUNT(*) AS scans, COUNT(DISTINCT s.number) AS scanned, MAX(s.at) AS last FROM scans s JOIN cards c ON c.number = s.number WHERE s.kind = \'welcome\' GROUP BY c.design';
        foreach ($this->db->query($scans) as $r) {
            $rows[$r['design']]['scans'] = (int) $r['scans'];
            $rows[$r['design']]['scanned'] = (int) $r['scanned'];
            $rows[$r['design']]['last'] = $r['last'];
        }
        ksort($rows, SORT_STRING);
        return $rows;
    }

    // Kennzahlen für das Dashboard. $scope: ['user_id' => …] oder ['username' => …] (nur dessen Aufträge) oder [] (alle).
    // Gezählt wird nach dem Zeitpunkt des Ereignisses: Erzeugen (Auftrag), Klick auf den QR-Code (Scan), Einlösen.
    // $year Jahr, $month 1 bis 12 oder null (ganzes Jahr).
    public function dashboard(array $scope, int $year, ?int $month = null): array
    {
        [$clause, $args] = match (true) {
            isset($scope['user_id']) => [' AND j.user_id = :who', ['who' => $scope['user_id']]],
            isset($scope['username']) => [' AND j.username = :who', ['who' => $scope['username']]],
            default => ['', []],
        };
        $run = function (string $sql, array $extra = []) use ($args): array {
            $statement = $this->db->prepare($sql);
            $statement->execute($args + $extra);
            return $statement->fetchAll();
        };
        $y = ['y' => sprintf('%04d', $year)];
        $joins = 'FROM cards c JOIN jobs j ON j.id = c.job_id';
        $scanJoins = 'FROM scans s JOIN cards c ON c.number = s.number JOIN jobs j ON j.id = c.job_id';
        $months = array_fill(1, 12, ['generated' => 0, 'scans' => 0, 'scanned' => 0, 'redeemed' => 0]);
        $designs = [];
        $touch = static function (array &$designs, string $design): void {
            $designs[$design] ??= ['generated' => 0, 'scans' => 0, 'scanned' => 0, 'redeemed' => 0];
        };
        $inMonth = static fn (int $m): bool => $month === null || $m === $month;
        foreach ($run("SELECT CAST(substr(j.created_at, 6, 2) AS INTEGER) AS m, c.design, COUNT(*) AS n $joins WHERE substr(j.created_at, 1, 4) = :y $clause GROUP BY m, c.design", $y) as $r) {
            $months[(int) $r['m']]['generated'] += (int) $r['n'];
            if ($inMonth((int) $r['m'])) {
                $touch($designs, $r['design']);
                $designs[$r['design']]['generated'] += (int) $r['n'];
            }
        }
        foreach ($run("SELECT CAST(substr(s.at, 6, 2) AS INTEGER) AS m, c.design, COUNT(*) AS n, COUNT(DISTINCT s.number) AS d $scanJoins WHERE s.kind = 'welcome' AND substr(s.at, 1, 4) = :y $clause GROUP BY m, c.design", $y) as $r) {
            $months[(int) $r['m']]['scans'] += (int) $r['n'];
            $months[(int) $r['m']]['scanned'] += (int) $r['d'];
            if ($inMonth((int) $r['m'])) {
                $touch($designs, $r['design']);
                $designs[$r['design']]['scans'] += (int) $r['n'];
            }
        }
        foreach ($run("SELECT CAST(substr(c.redeemed_at, 6, 2) AS INTEGER) AS m, c.design, COUNT(*) AS n $joins WHERE c.redeemed_at IS NOT NULL AND substr(c.redeemed_at, 1, 4) = :y $clause GROUP BY m, c.design", $y) as $r) {
            $months[(int) $r['m']]['redeemed'] += (int) $r['n'];
            if ($inMonth((int) $r['m'])) {
                $touch($designs, $r['design']);
                $designs[$r['design']]['redeemed'] += (int) $r['n'];
            }
        }
        // Verschiedene gescannte Karten im Zeitraum (nicht aus den Monaten addierbar)
        $period = $month === null ? 'substr(s.at, 1, 4) = :y' : 'substr(s.at, 1, 7) = :y';
        $periodArg = ['y' => sprintf($month === null ? '%04d' : '%04d-%02d', $year, $month)];
        $scanned = 0;
        foreach ($run("SELECT c.design, COUNT(DISTINCT s.number) AS d $scanJoins WHERE s.kind = 'welcome' AND $period $clause GROUP BY c.design", $periodArg) as $r) {
            $touch($designs, $r['design']);
            $designs[$r['design']]['scanned'] = (int) $r['d'];
            $scanned += (int) $r['d'];
        }
        $top = $run("SELECT s.number, c.design, COUNT(*) AS n $scanJoins WHERE s.kind = 'welcome' AND $period $clause GROUP BY s.number ORDER BY n DESC, s.number LIMIT 5", $periodArg);
        $all = $run("SELECT COUNT(*) AS generated, COUNT(c.redeemed_at) AS redeemed $joins WHERE 1 = 1 $clause")[0];
        $allScanned = (int) $run("SELECT COUNT(DISTINCT s.number) AS d $scanJoins WHERE s.kind = 'welcome' $clause")[0]['d'];
        $years = [];
        foreach ($run("SELECT DISTINCT substr(j.created_at, 1, 4) AS y FROM jobs j WHERE 1 = 1 $clause") as $r) {
            $years[] = (int) $r['y'];
        }
        $years = array_values(array_unique([...$years, (int) date('Y')]));
        rsort($years);
        ksort($designs, SORT_STRING);
        $sum = static fn (string $k): int => array_sum(array_column($month === null ? $months : [$months[$month]], $k));
        return [
            'months' => $months, 'designs' => $designs, 'top' => $top, 'years' => $years,
            'period' => ['generated' => $sum('generated'), 'scans' => $sum('scans'), 'scanned' => $scanned, 'redeemed' => $sum('redeemed')],
            'all' => ['generated' => (int) $all['generated'], 'scanned' => $allScanned, 'redeemed' => (int) $all['redeemed']],
        ];
    }

    // Wer Aufträge hat: für die Auswahl in der Admin-Ansicht (Anzeigename, Portal-ID oder null)
    public function printers(): array
    {
        return $this->db->query('SELECT username, user_id, COUNT(*) AS jobs FROM jobs GROUP BY COALESCE(user_id, username) ORDER BY username COLLATE NOCASE')->fetchAll();
    }

    // Geheimer Zusatzcode im Gutschein-QR, damit man Nummern nicht einfach durchprobieren kann.
    public function code(string $number): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $hash = hash_hmac('sha256', $number, $this->secret, true);
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[ord($hash[$i]) % 32];
        }
        return $code;
    }

    // Prüfziffer nach Luhn über die Ziffern der Kartennummer.
    public static function checkDigit(string $number): int
    {
        $digits = strrev((string) preg_replace('/\D/', '', $number));
        $sum = 0;
        foreach (str_split($digits) as $i => $digit) {
            $value = (int) $digit * ($i % 2 === 0 ? 2 : 1);
            $sum += $value > 9 ? $value - 9 : $value;
        }
        return (10 - $sum % 10) % 10;
    }

    // Gutscheine gelten bis Ende des Jahres nach dem Druckjahr.
    public static function validUntil(string $number): string
    {
        return ((int) substr($number, 0, 4) + 1) . '-12-31';
    }
}
