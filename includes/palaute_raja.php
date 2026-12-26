<?php
/**
 * Palautelomakkeen pyyntöraja (palaute.php). Tiedostossa vain IP-tiivisteet ja aikaleimat; vanhat (yli vrk)
 * karsitaan joka kerralla. Palauttaa syyn, jotta lomake voi näyttää oikean viestin:
 *   'ok'    = viesti saa lähteä (aikaleima tallennettu)
 *   'vali'  = sama IP liian pian edellisen jälkeen → "odota hetki"
 *   'paiva' = vuorokauden raja täynnä (sama IP tai koko sivusto) → "kokeile huomenna"
 * Jos tiedostoa ei saada auki, ei estetä (lomake ei saa lakata toimimasta levyongelman takia).
 */
function palaute_raja(string $file, string $ipHash, int $now, int $vali, int $ipPaiva, int $kaikkiPaiva): string
{
    $fp = @fopen($file, 'c+');
    if ($fp === false) { return 'ok'; }
    try {
        flock($fp, LOCK_EX);
        $data = json_decode((string) stream_get_contents($fp), true);
        if (!is_array($data)) { $data = []; }
        foreach ($data as $k => $list) {
            $data[$k] = array_values(array_filter((array) $list, fn($t) => is_int($t) && $t > $now - 86400));
            if (!$data[$k]) { unset($data[$k]); }
        }
        $mine = $data[$ipHash] ?? [];
        $all  = $data['_all'] ?? [];
        if (count($mine) >= $ipPaiva || count($all) >= $kaikkiPaiva) { return 'paiva'; }
        if ($mine && $now - max($mine) < $vali) { return 'vali'; }
        $data[$ipHash][] = $now;
        $data['_all'][]  = $now;
        ftruncate($fp, 0); rewind($fp);
        fwrite($fp, (string) json_encode($data));
        fflush($fp);
        return 'ok';
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}
