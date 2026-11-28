-- Oma kävijälaskuri (laskuri.php). Taulu luodaan myös automaattisesti ensimmäisellä käynnillä.
-- Ei henkilötietoja: vain päivä, sivu tai tapahtuma, kieli ja määrä.
CREATE TABLE IF NOT EXISTS statistika (
    diena   DATE NOT NULL,
    veids   ENUM('sivu','tapahtuma') NOT NULL DEFAULT 'sivu',
    objekts VARCHAR(100) NOT NULL,
    valoda  CHAR(2) NOT NULL DEFAULT 'lv',
    skaits  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (diena, veids, objekts, valoda)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
