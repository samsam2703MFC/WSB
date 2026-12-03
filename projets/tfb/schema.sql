-- The Franchise Buddy (projet « tfb ») : les demandes de devis envoyées par le site.
-- Appliqué par wsm à chaque installation (cmd_projet) : rejouable, rien n'est écrasé.
-- Un changement de colonne plus tard : un ALTER qui vérifie d'abord (information_schema).
CREATE TABLE IF NOT EXISTS tfb_demandes (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero             VARCHAR(20)  NOT NULL DEFAULT '',
  recue_le           DATETIME     NOT NULL,
  statut             VARCHAR(12)  NOT NULL DEFAULT 'nouvelle',
  societe            VARCHAR(190) NOT NULL,
  contact            VARCHAR(120) NOT NULL DEFAULT '',
  email              VARCHAR(190) NOT NULL,
  telephone          VARCHAR(40)  NOT NULL DEFAULT '',
  tva                VARCHAR(30)  NOT NULL DEFAULT '',
  pays               CHAR(2)      NOT NULL DEFAULT 'BE',
  adresse            VARCHAR(255) NOT NULL DEFAULT '',
  formule            VARCHAR(20)  NOT NULL DEFAULT '',
  points_de_vente    INT UNSIGNED NOT NULL DEFAULT 1,
  facturation        VARCHAR(8)   NOT NULL DEFAULT 'mois',
  paiement           VARCHAR(8)   NOT NULL DEFAULT '',
  mensuel_ht_cents   INT UNSIGNED NULL,
  recurrent_ht_cents INT UNSIGNED NULL,
  unique_ht_cents    INT UNSIGNED NOT NULL DEFAULT 0,
  lignes             TEXT         NOT NULL,
  message            TEXT         NULL,
  ip                 VARCHAR(45)  NOT NULL DEFAULT '',
  traitee_par        VARCHAR(120) NULL,
  traitee_le         DATETIME     NULL,
  KEY tfb_demandes_recue (recue_le),
  KEY tfb_demandes_ip (ip, recue_le)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
