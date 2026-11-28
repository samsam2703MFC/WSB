# SEO des webshops — page par page

28 novembre 2026. Code commun à toutes les boutiques : `generique/shop/seo.php`
(les fonctions), `layout.php` (l'en-tête de chaque page), `index.php` (ce que
chaque page déclare). Repères : les boutiques de dropshipping qui marchent
(collections indexables, fiches riches, livraison et retours balisés, liens
publicitaires sans doublons, partages avec prix).

| Page | Index | Titre / description | Données structurées | Autres |
| --- | --- | --- | --- | --- |
| Accueil `/` | oui | titre de la boutique, sa description | **OnlineStore** (nom, logo, raison sociale, e-mail, téléphone, adresse, profils Facebook/Instagram, politique de retour) + **WebSite** | og:site_name |
| Rayon `/?k=3` | oui, **canonique avec `?k=`** | « Rayon – Marque » ; description propre (ou générée : nombre de produits, premiers noms) | **CollectionPage** + **ItemList** (30 produits) + **BreadcrumbList** | image de partage = 1re photo du rayon ; dans le sitemap |
| Fiche `/p/…` | oui | « Produit – Marque » ; description en texte, coupée à un mot | **Product** : prix = prix affiché, catégorie, GTIN/SKU, marque, photos, **priceValidUntil**, vendeur, **livraison** (tarif, délais), **retour 14 jours** ; sans stock → **BackOrder** | `product:price:amount`, `product:availability`… pour Facebook/Instagram/Pinterest ; photos dans le sitemap |
| Pages (Strony) | oui | titre et description saisis en console | — | — |
| Règlement, confidentialité | oui | **description propre** (titre, vendeur, début du texte) | — | — |
| Kontakt | oui | titre, chapeau | **ContactPage** reliée à la boutique | — |
| Zwroty | oui | titre, chapeau | (politique de retour portée par la boutique et chaque offre) | — |
| Panier, caisse, commande, paiement, newsletter | **non** (noindex, noarchive) | — | — | interdits dans robots.txt |
| Toute page en erreur (404, 503) | **non**, automatiquement | — | — | un produit retiré ne devient plus une page indexée |

Règles transversales :

- **Une canonique par page**, absolue ; les paramètres publicitaires (`utm_*`,
  `fbclid`, `gclid`) n'y entrent jamais — une campagne ne crée pas de doublons ;
  ceux qui font la page (`?k=`) y restent.
- **hreflang** absolus, complets, réciproques, avec `x-default`, pour les seules
  langues publiées.
- **Descriptions** : du texte, sans balise, coupées à un mot sous 160 caractères.
- **Sitemap** : accueil, rayons, fiches (avec leurs photos), pages, formulaires,
  contact, retours — chacun dans toutes les langues publiées.
- **Flux Merchant/Meta** (`/feed/produkty.xml`) : un produit sans stock est
  `backorder` avec une date (deux semaines), plus `out_of_stock` : la boutique
  accepte la commande (« Na zamówienie »), le flux ne doit pas le retirer des
  annonces.

Vérifier : servir la vitrine (`generique/shop/serve.sh`) puis
`php tests/e2e_seo.php` (rayons, fiches, 404, pages légales, contact, sitemap).
