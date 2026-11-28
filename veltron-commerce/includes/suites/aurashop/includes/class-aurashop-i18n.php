<?php
/**
 * Smart Multilingual, Canonical Taxonomy & Color Intelligence Engine v3.4.
 *
 * Full native support for WPML, Polylang, TranslatePress, Weglot, Falang, qTranslate-XT,
 * URL language prefixes (/de/, /fr/, /it/, /es/, /nl/, /pl/, /pt/, /en/, /fa/, /ar/, /tr/, /ru/)
 * + WooCommerce Core `.mo` automatic fallback for 100+ additional WordPress locales!
 *
 * @package AuraShop_Smart_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AuraShop_I18n {

	/**
	 * Singleton instance.
	 *
	 * @var AuraShop_I18n|null
	 */
	private static $instance = null;

	/**
	 * Explicit language code forced during AJAX / REST requests.
	 *
	 * @var string
	 */
	private $forced_lang = '';

	/**
	 * Known ISO-639-1 language prefixes used in multilingual WordPress URLs.
	 *
	 * @var string[]
	 */
	private static $known_url_langs = array(
		'de', 'fr', 'en', 'it', 'es', 'nl', 'pl', 'pt', 'fa', 'ar', 'tr',
		'ru', 'sv', 'da', 'no', 'nb', 'fi', 'cs', 'sk', 'hu', 'ro', 'bg',
		'el', 'uk', 'hr', 'sl', 'lt', 'lv', 'et', 'he', 'ja', 'ko', 'zh',
	);

	/**
	 * Built-in luxury boutique UI dictionaries across active languages.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static $dictionary = array(
		'de' => array(
			'widget_category'      => 'Smart Filter Suite',
			'missing_wc'           => 'Smart Filter Suite erfordert ein installiertes und aktiviertes WooCommerce.',
			'missing_elementor'    => 'Smart Filter Suite erfordert ein installiertes und aktiviertes Elementor.',
			'filters'              => 'Filter',
			'all_filters'          => 'Alle Filter',
			'filter_products'      => 'Produkte filtern',
			'clear_all'            => 'Alle löschen',
			'reset_filters'        => 'Filter zurücksetzen',
			'apply_filters'        => 'Filter anwenden',
			'show_results'         => 'Produkte anzeigen',
			'search_products'      => 'Produkte suchen...',
			'search_in_filter'     => 'Optionen suchen...',
			'categories'           => 'Kategorien',
			'all_categories'       => 'Alle Kategorien',
			'all_products'         => 'Alle',
			'filtering_results'    => 'Ergebnisse werden aktualisiert...',
			'filter_error_retry'   => 'Filter konnten nicht geladen werden. Bitte erneut versuchen.',
			'retry'                => 'Erneut versuchen',
			'clear_search'         => 'Suche löschen',
			'brands'               => 'Marken',
			'tags'                 => 'Schlagwörter',
			'price_range'          => 'Preisspanne',
			'min_price'            => 'Min.',
			'max_price'            => 'Max.',
			'availability'         => 'Verfügbarkeit & Sale',
			'in_stock_only'        => 'Nur auf Lager',
			'on_sale_only'         => 'Im Angebot',
			'featured_only'        => 'Tipp',
			'rating'               => 'Kundenbewertung',
			'and_up'               => '& mehr',
			'active_filters'       => 'Aktive Filter:',
			'showing_results'      => 'Ergebnisse %1$s–%2$s von %3$s werden angezeigt',
			'showing_single'       => '%1$s Ergebnisse werden angezeigt',
			'no_products_title'    => 'Keine passenden Produkte gefunden',
			'no_products_found'    => 'Keine passenden Produkte gefunden',
			'no_products_desc'     => 'Bitte passen Sie Ihre Filterauswahl an oder setzen Sie die Filter zurück.',
			'no_products_hint'     => 'Bitte passen Sie Ihre Filterauswahl an oder setzen Sie die Filter zurück.',
			'show_per_page'        => 'Anzeigen',
			'show_label'           => 'Anzeigen',
			'show_sidebar'         => 'Filter anzeigen',
			'filter_button'        => 'Filter',
			'filter_heading'       => 'Filter',
			'filter_widget_title'  => 'Veltron Smart Filter',
			'archive_widget_title' => 'Veltron Produkt-Archiv',
			'search_placeholder'   => 'Produkte suchen...',
			'search_in_group'      => 'Optionen suchen...',
			'price_from'           => 'Von',
			'price_to'             => 'Bis',
			'stock_status'         => 'Verfügbarkeit & Sale',
			'sort_by'              => 'Sortieren',
			'subcategories'        => 'Unterkategorien',
			'products_label'       => 'Produkte',
			'view_product'         => 'Zum Produkt',
			'badge_hot'            => 'Tipp',
			'badge_soldout'        => 'Ausverkauft',
			'sort_default'         => 'Standardsortierung',
			'sort_popularity'      => 'Nach Beliebtheit sortieren',
			'sort_rating'          => 'Nach Durchschnittsbewertung sortieren',
			'sort_date'            => 'Nach Aktualität sortieren',
			'sort_price_asc'       => 'Preis: aufsteigend',
			'sort_price_desc'      => 'Preis: absteigend',
			'add_to_cart'          => 'In den Warenkorb',
			'added_to_cart'        => 'Hinzugefügt',
			'select_options'       => 'Optionen wählen',
			'choose_variation'   => 'Bitte zuerst eine Variante wählen',
			'add_failed'         => 'Konnte nicht hinzugefügt werden',
			'read_more'            => 'Details ansehen',
			'out_of_stock'         => 'Ausverkauft',
			'quick_view'           => 'Schnellansicht',
			'wishlist'             => 'Zur Wunschliste hinzufügen',
			'compare'              => 'Vergleichen',
			'badge_new'            => 'Neu',
			'badge_featured'       => 'Tipp',
			'badge_sale'           => 'Sale',
			'load_more'            => 'Mehr Produkte laden',
			'loading'              => 'Wird geladen...',
			'close'                => 'Schließen',
			'view_full_details'    => 'Zum Produkt',
			'sku'                  => 'Art.-Nr.:',
			'category_label'       => 'Kategorie:',
			'more_options'         => 'weitere Optionen',
			'grid_2'               => '2 Spalten',
			'grid_3'               => '3 Spalten',
			'grid_4'               => '4 Spalten',
			'variant_prefix'       => 'Modell ',
			'ring_size_prefix'     => 'Gr. ',
			'price_from_prefix'    => 'Ab',
			'variants_label'       => 'Ausführung',
			'qv_availability'      => 'Verfügbarkeit',
			'qv_in_stock'          => 'Auf Lager',
			'order_now'            => 'Bestellen',
			'add_item'             => '+ In den Korb',
			'fresh_badge'          => 'Frisch',
		),
		'fr' => array(
			'widget_category'      => 'Smart Filter Suite',
			'missing_wc'           => 'Smart Filter Suite nécessite l’installation et l’activation de WooCommerce.',
			'missing_elementor'    => 'Smart Filter Suite nécessite l’installation et l’activation d’Elementor.',
			'filters'              => 'Filtres',
			'all_filters'          => 'Tous les filtres',
			'filter_products'      => 'Filtrer les produits',
			'clear_all'            => 'Effacer tout',
			'reset_filters'        => 'Réinitialiser les filtres',
			'apply_filters'        => 'Appliquer les filtres',
			'show_results'         => 'Voir les produits',
			'search_products'      => 'Rechercher des produits...',
			'search_in_filter'     => 'Rechercher une option...',
			'categories'           => 'Catégories',
			'all_categories'       => 'Toutes les catégories',
			'all_products'         => 'Tout',
			'filtering_results'    => 'Mise à jour des produits...',
			'filter_error_retry'   => 'Impossible de charger les filtres. Veuillez réessayer.',
			'retry'                => 'Réessayer',
			'clear_search'         => 'Effacer la recherche',
			'brands'               => 'Marques',
			'tags'                 => 'Étiquettes',
			'price_range'          => 'Fourchette de prix',
			'min_price'            => 'Min.',
			'max_price'            => 'Max.',
			'availability'         => 'Disponibilité & Offres',
			'in_stock_only'        => 'En stock uniquement',
			'on_sale_only'         => 'En promotion',
			'featured_only'        => 'Coup de cœur',
			'rating'               => 'Avis clients',
			'and_up'               => '& plus',
			'active_filters'       => 'Filtres actifs :',
			'showing_results'      => 'Affichage de %1$s–%2$s sur %3$s résultats',
			'showing_single'       => 'Affichage de %1$s résultats',
			'no_products_title'    => 'Aucun produit correspondant trouvé',
			'no_products_found'    => 'Aucun produit correspondant trouvé',
			'no_products_desc'     => 'Veuillez modifier ou réinitialiser vos filtres sélectionnés.',
			'no_products_hint'     => 'Veuillez modifier ou réinitialiser vos filtres sélectionnés.',
			'show_per_page'        => 'Afficher',
			'show_label'           => 'Afficher',
			'show_sidebar'         => 'Afficher les filtres',
			'filter_button'        => 'Filtrer',
			'filter_heading'       => 'Filtres',
			'filter_widget_title'  => 'Veltron Filtre Intelligent',
			'archive_widget_title' => 'Veltron Archive Produits',
			'search_placeholder'   => 'Rechercher des produits...',
			'search_in_group'      => 'Rechercher une option...',
			'price_from'           => 'De',
			'price_to'             => 'À',
			'stock_status'         => 'Disponibilité & Promo',
			'sort_by'              => 'Trier par',
			'subcategories'        => 'Sous-catégories',
			'products_label'       => 'produits',
			'view_product'         => 'Voir le produit',
			'badge_hot'            => 'Top',
			'badge_soldout'        => 'Épuisé',
			'sort_default'         => 'Tri par défaut',
			'sort_popularity'      => 'Trier par popularité',
			'sort_rating'          => 'Trier par note moyenne',
			'sort_date'            => 'Trier du plus récent au plus ancien',
			'sort_price_asc'       => 'Tarif croissant',
			'sort_price_desc'      => 'Tarif décroissant',
			'add_to_cart'          => 'Ajouter au panier',
			'added_to_cart'        => 'Ajouté',
			'select_options'       => 'Choisir les options',
			'choose_variation'   => 'Veuillez d\'abord choisir une option',
			'add_failed'         => 'Ajout impossible',
			'read_more'            => 'Voir le produit',
			'out_of_stock'         => 'Rupture de stock',
			'quick_view'           => 'Aperçu rapide',
			'wishlist'             => 'Ajouter aux favoris',
			'compare'              => 'Comparer',
			'badge_new'            => 'Nouveau',
			'badge_featured'       => 'Coup de cœur',
			'badge_sale'           => 'Promo',
			'load_more'            => 'Afficher plus de produits',
			'loading'              => 'Chargement...',
			'close'                => 'Fermer',
			'view_full_details'    => 'Voir la fiche produit',
			'sku'                  => 'UGS :',
			'category_label'       => 'Catégorie :',
			'more_options'         => 'autres options',
			'grid_2'               => '2 colonnes',
			'grid_3'               => '3 colonnes',
			'grid_4'               => '4 colonnes',
			'variant_prefix'       => 'Modèle ',
			'ring_size_prefix'     => 'Taille ',
			'price_from_prefix'    => 'À partir de',
			'variants_label'       => 'Options',
			'qv_availability'      => 'Disponibilité',
			'qv_in_stock'          => 'En stock',
			'order_now'            => 'Commander',
			'add_item'             => '+ Ajouter',
			'fresh_badge'          => 'Frais',
		),
		'en' => array(
			'widget_category'      => 'Smart Filter Suite',
			'missing_wc'           => 'Smart Filter Suite requires WooCommerce to be installed and activated.',
			'missing_elementor'    => 'Smart Filter Suite requires Elementor to be installed and activated.',
			'filters'              => 'Filters',
			'all_filters'          => 'All Filters',
			'filter_products'      => 'Filter Products',
			'clear_all'            => 'Clear All',
			'reset_filters'        => 'Reset All Filters',
			'apply_filters'        => 'Apply Filters',
			'show_results'         => 'Show Products',
			'search_products'      => 'Search products...',
			'search_in_filter'     => 'Search options...',
			'categories'           => 'Categories',
			'all_categories'       => 'All Categories',
			'all_products'         => 'All',
			'filtering_results'    => 'Updating products...',
			'filter_error_retry'   => 'Could not update products. Please try again.',
			'retry'                => 'Retry',
			'clear_search'         => 'Clear search',
			'brands'               => 'Brands',
			'tags'                 => 'Tags',
			'price_range'          => 'Price Range',
			'min_price'            => 'Min',
			'max_price'            => 'Max',
			'availability'         => 'Availability & Deals',
			'in_stock_only'        => 'In Stock Only',
			'on_sale_only'         => 'On Sale',
			'featured_only'        => 'Featured',
			'rating'               => 'Customer Rating',
			'and_up'               => '& Up',
			'active_filters'       => 'Active Filters:',
			'showing_results'      => 'Showing %1$s–%2$s of %3$s products',
			'showing_single'       => 'Showing %1$s products',
			'no_products_title'    => 'No matching products found',
			'no_products_found'    => 'No matching products found',
			'no_products_desc'     => 'Try adjusting or clearing some of your selected filters.',
			'no_products_hint'     => 'Try adjusting or clearing some of your selected filters.',
			'show_per_page'        => 'Show:',
			'show_label'           => 'Show',
			'show_sidebar'         => 'Open Filters',
			'filter_button'        => 'Filter',
			'filter_heading'       => 'Smart Filters',
			'filter_widget_title'  => 'Veltron Smart Filter',
			'archive_widget_title' => 'Veltron Product Archive',
			'search_placeholder'   => 'Search products...',
			'search_in_group'      => 'Search options...',
			'price_from'           => 'From',
			'price_to'             => 'To',
			'stock_status'         => 'Availability & Sale',
			'sort_by'              => 'Sort by',
			'subcategories'        => 'Subcategories',
			'products_label'       => 'products',
			'view_product'         => 'View Product',
			'badge_hot'            => 'Hot',
			'badge_soldout'        => 'Sold Out',
			'sort_default'         => 'Default sorting',
			'sort_popularity'      => 'Sort by popularity',
			'sort_rating'          => 'Sort by average rating',
			'sort_date'            => 'Sort by latest',
			'sort_price_asc'       => 'Price: low to high',
			'sort_price_desc'      => 'Price: high to low',
			'add_to_cart'          => 'Add to Cart',
			'added_to_cart'        => 'Added',
			'select_options'       => 'Select Options',
			'choose_variation'   => 'Please choose an option first',
			'add_failed'         => 'Could not be added',
			'read_more'            => 'View Product',
			'out_of_stock'         => 'Sold Out',
			'quick_view'           => 'Quick View',
			'wishlist'             => 'Add to Wishlist',
			'compare'              => 'Compare',
			'badge_new'            => 'New',
			'badge_featured'       => 'Featured',
			'badge_sale'           => 'Sale',
			'load_more'            => 'Load More Products',
			'loading'              => 'Loading...',
			'close'                => 'Close',
			'view_full_details'    => 'View Full Product',
			'sku'                  => 'SKU:',
			'category_label'       => 'Category:',
			'more_options'         => 'more options',
			'grid_2'               => '2 Columns',
			'grid_3'               => '3 Columns',
			'grid_4'               => '4 Columns',
			'variant_prefix'       => 'Style ',
			'ring_size_prefix'     => 'Size ',
			'price_from_prefix'    => 'From',
			'variants_label'       => 'Options',
			'qv_availability'      => 'Availability',
			'qv_in_stock'          => 'In Stock',
			'order_now'            => 'Order Now',
			'add_item'             => '+ Add',
			'fresh_badge'          => 'Fresh',
		),
		'it' => array(
			'widget_category'      => 'Smart Filter Suite',
			'missing_wc'           => 'Smart Filter Suite richiede WooCommerce installato e attivo.',
			'missing_elementor'    => 'Smart Filter Suite richiede Elementor installato e attivo.',
			'filters'              => 'Filtri',
			'all_filters'          => 'Tutti i filtri',
			'filter_products'      => 'Filtra prodotti',
			'clear_all'            => 'Cancella tutto',
			'reset_filters'        => 'Reimposta filtri',
			'apply_filters'        => 'Applica filtri',
			'show_results'         => 'Mostra prodotti',
			'search_products'      => 'Cerca prodotti...',
			'search_in_filter'     => 'Cerca opzioni...',
			'categories'           => 'Categorie',
			'all_categories'       => 'Tutte le categorie',
			'all_products'         => 'Tutti',
			'filtering_results'    => 'Aggiornamento prodotti...',
			'filter_error_retry'   => 'Impossibile aggiornare i filtri. Riprova.',
			'retry'                => 'Riprova',
			'clear_search'         => 'Cancella ricerca',
			'brands'               => 'Marchi',
			'tags'                 => 'Tag',
			'price_range'          => 'Fascia di prezzo',
			'min_price'            => 'Min.',
			'max_price'            => 'Max.',
			'availability'         => 'Disponibilità & Offerte',
			'in_stock_only'        => 'Solo disponibili',
			'on_sale_only'         => 'In offerta',
			'featured_only'        => 'In evidenza',
			'rating'               => 'Valutazione clienti',
			'and_up'               => 'e oltre',
			'active_filters'       => 'Filtri attivi:',
			'showing_results'      => 'Visualizzazione di %1$s–%2$s di %3$s risultati',
			'showing_single'       => 'Visualizzazione di %1$s risultati',
			'no_products_title'    => 'Nessun prodotto trovato',
			'no_products_found'    => 'Nessun prodotto trovato',
			'no_products_desc'     => 'Prova a modificare o reimpostare i filtri selezionati.',
			'no_products_hint'     => 'Prova a modificare o reimpostare i filtri selezionati.',
			'show_per_page'        => 'Mostra',
			'show_label'           => 'Mostra',
			'show_sidebar'         => 'Apri filtri',
			'filter_button'        => 'Filtra',
			'filter_heading'       => 'Filtri',
			'filter_widget_title'  => 'Veltron Smart Filter',
			'archive_widget_title' => 'Veltron Archivio Prodotti',
			'search_placeholder'   => 'Cerca prodotti...',
			'search_in_group'      => 'Cerca opzioni...',
			'price_from'           => 'Da',
			'price_to'             => 'A',
			'stock_status'         => 'Disponibilità & Saldi',
			'sort_by'              => 'Ordina per',
			'subcategories'        => 'Sottocategorie',
			'products_label'       => 'prodotti',
			'view_product'         => 'Vedi prodotto',
			'badge_hot'            => 'Top',
			'badge_soldout'        => 'Esaurito',
			'sort_default'         => 'Ordinamento predefinito',
			'sort_popularity'      => 'Ordina per popolarità',
			'sort_rating'          => 'Ordina per valutazione media',
			'sort_date'            => 'Ordina per gli ultimi',
			'sort_price_asc'       => 'Prezzo: dal più economico',
			'sort_price_desc'      => 'Prezzo: dal più caro',
			'add_to_cart'          => 'Aggiungi al carrello',
			'added_to_cart'        => 'Aggiunto',
			'select_options'       => 'Scegli opzioni',
			'choose_variation'   => 'Scegli prima un\'opzione',
			'add_failed'         => 'Impossibile aggiungere',
			'read_more'            => 'Vedi prodotto',
			'out_of_stock'         => 'Esaurito',
			'quick_view'           => 'Vista rapida',
			'wishlist'             => 'Aggiungi ai preferiti',
			'compare'              => 'Confronta',
			'badge_new'            => 'Nuovo',
			'badge_featured'       => 'Scelta Top',
			'badge_sale'           => 'Offerta',
			'load_more'            => 'Carica altri prodotti',
			'loading'              => 'Caricamento...',
			'close'                => 'Chiudi',
			'view_full_details'    => 'Vedi dettagli',
			'sku'                  => 'COD:',
			'category_label'       => 'Categoria:',
			'more_options'         => 'altre opzioni',
			'grid_2'               => '2 colonne',
			'grid_3'               => '3 colonne',
			'grid_4'               => '4 colonne',
			'variant_prefix'       => 'Modello ',
			'ring_size_prefix'     => 'Mis. ',
			'price_from_prefix'    => 'Da',
			'variants_label'       => 'Opzioni',
			'qv_availability'      => 'Disponibilità',
			'qv_in_stock'          => 'Disponibile',
		),
		'es' => array(
			'widget_category'      => 'Smart Filter Suite',
			'missing_wc'           => 'Smart Filter Suite requiere que WooCommerce esté instalado y activo.',
			'missing_elementor'    => 'Smart Filter Suite requiere que Elementor esté instalado y activo.',
			'filters'              => 'Filtros',
			'all_filters'          => 'Todos los filtros',
			'filter_products'      => 'Filtrar productos',
			'clear_all'            => 'Borrar todo',
			'reset_filters'        => 'Restablecer filtros',
			'apply_filters'        => 'Aplicar filtros',
			'show_results'         => 'Ver productos',
			'search_products'      => 'Buscar productos...',
			'search_in_filter'     => 'Buscar opciones...',
			'categories'           => 'Categorías',
			'all_categories'       => 'Todas las categorías',
			'all_products'         => 'Todo',
			'filtering_results'    => 'Actualizando productos...',
			'filter_error_retry'   => 'No se pudieron cargar los filtros. Inténtalo de nuevo.',
			'retry'                => 'Reintentar',
			'clear_search'         => 'Borrar búsqueda',
			'brands'               => 'Marcas',
			'tags'                 => 'Etiquetas',
			'price_range'          => 'Rango de precios',
			'min_price'            => 'Mín.',
			'max_price'            => 'Máx.',
			'availability'         => 'Disponibilidad y Ofertas',
			'in_stock_only'        => 'Solo en stock',
			'on_sale_only'         => 'En oferta',
			'featured_only'        => 'Destacados',
			'rating'               => 'Valoración',
			'and_up'               => 'o más',
			'active_filters'       => 'Filtros activos:',
			'showing_results'      => 'Mostrando %1$s–%2$s de %3$s resultados',
			'showing_single'       => 'Mostrando %1$s resultados',
			'no_products_title'    => 'No se encontraron productos',
			'no_products_found'    => 'No se encontraron productos',
			'no_products_desc'     => 'Prueba a ajustar o borrar algunos de los filtros seleccionados.',
			'no_products_hint'     => 'Prueba a ajustar o borrar algunos de los filtros seleccionados.',
			'show_per_page'        => 'Mostrar',
			'show_label'           => 'Mostrar',
			'show_sidebar'         => 'Abrir filtros',
			'filter_button'        => 'Filtrar',
			'filter_heading'       => 'Filtros',
			'filter_widget_title'  => 'Veltron Smart Filter',
			'archive_widget_title' => 'Veltron Archivo de Productos',
			'search_placeholder'   => 'Buscar productos...',
			'search_in_group'      => 'Buscar opciones...',
			'price_from'           => 'Desde',
			'price_to'             => 'Hasta',
			'stock_status'         => 'Disponibilidad y Ofertas',
			'sort_by'              => 'Ordenar por',
			'subcategories'        => 'Subcategorías',
			'products_label'       => 'productos',
			'view_product'         => 'Ver producto',
			'badge_hot'            => 'Destacado',
			'badge_soldout'        => 'Agotado',
			'sort_default'         => 'Orden predeterminado',
			'sort_popularity'      => 'Ordenar por popularidad',
			'sort_rating'          => 'Ordenar por calificación media',
			'sort_date'            => 'Ordenar por los últimos',
			'sort_price_asc'       => 'Precio: de menor a mayor',
			'sort_price_desc'      => 'Precio: de mayor a menor',
			'add_to_cart'          => 'Añadir al carrito',
			'added_to_cart'        => 'Añadido',
			'select_options'       => 'Seleccionar opciones',
			'choose_variation'   => 'Elige primero una opción',
			'add_failed'         => 'No se pudo añadir',
			'read_more'            => 'Ver producto',
			'out_of_stock'         => 'Agotado',
			'quick_view'           => 'Vista rápida',
			'wishlist'             => 'Añadir a favoritos',
			'compare'              => 'Comparar',
			'badge_new'            => 'Nuevo',
			'badge_featured'       => 'Top',
			'badge_sale'           => 'Oferta',
			'load_more'            => 'Cargar más productos',
			'loading'              => 'Cargando...',
			'close'                => 'Cerrar',
			'view_full_details'    => 'Ver detalles',
			'sku'                  => 'SKU:',
			'category_label'       => 'Categoría:',
			'more_options'         => 'más opciones',
			'grid_2'               => '2 columnas',
			'grid_3'               => '3 columnas',
			'grid_4'               => '4 columnas',
			'variant_prefix'       => 'Modelo ',
			'ring_size_prefix'     => 'Talla ',
			'price_from_prefix'    => 'Desde',
			'variants_label'       => 'Opciones',
			'qv_availability'      => 'Disponibilidad',
			'qv_in_stock'          => 'Hay existencias',
		),
		'nl' => array(
			'widget_category'      => 'Smart Filter Suite',
			'missing_wc'           => 'Smart Filter Suite vereist een geïnstalleerde en geactiveerde WooCommerce.',
			'missing_elementor'    => 'Smart Filter Suite vereist een geïnstalleerde en geactiveerde Elementor.',
			'filters'              => 'Filters',
			'all_filters'          => 'Alle filters',
			'filter_products'      => 'Producten filteren',
			'clear_all'            => 'Alles wissen',
			'reset_filters'        => 'Filters wissen',
			'apply_filters'        => 'Filters toepassen',
			'show_results'         => 'Producten tonen',
			'search_products'      => 'Producten zoeken...',
			'search_in_filter'     => 'Opties zoeken...',
			'categories'           => 'Categorieën',
			'all_categories'       => 'Alle categorieën',
			'all_products'         => 'Alles',
			'filtering_results'    => 'Producten bijwerken...',
			'filter_error_retry'   => 'Kon producten niet laden. Probeer opnieuw.',
			'retry'                => 'Opnieuw',
			'clear_search'         => 'Zoekopdracht wissen',
			'brands'               => 'Merken',
			'tags'                 => 'Tags',
			'price_range'          => 'Prijsbereik',
			'min_price'            => 'Min.',
			'max_price'            => 'Max.',
			'availability'         => 'Voorraad & Aanbieding',
			'in_stock_only'        => 'Alleen op voorraad',
			'on_sale_only'         => 'In de uitverkoop',
			'featured_only'        => 'Aanrader',
			'rating'               => 'Klantbeoordeling',
			'and_up'               => '& hoger',
			'active_filters'       => 'Actieve filters:',
			'showing_results'      => '%1$s–%2$s van %3$s resultaten weergegeven',
			'showing_single'       => '%1$s resultaten weergegeven',
			'no_products_title'    => 'Geen bijpassende producten gevonden',
			'no_products_found'    => 'Geen bijpassende producten gevonden',
			'no_products_desc'     => 'Pas uw geselecteerde filters aan of wis ze.',
			'no_products_hint'     => 'Pas uw geselecteerde filters aan of wis ze.',
			'show_per_page'        => 'Tonen',
			'show_label'           => 'Tonen',
			'show_sidebar'         => 'Filters tonen',
			'filter_button'        => 'Filter',
			'filter_heading'       => 'Filters',
			'filter_widget_title'  => 'Veltron Smart Filter',
			'archive_widget_title' => 'Veltron Productarchief',
			'search_placeholder'   => 'Producten zoeken...',
			'search_in_group'      => 'Opties zoeken...',
			'price_from'           => 'Van',
			'price_to'             => 'Tot',
			'stock_status'         => 'Voorraad & Sale',
			'sort_by'              => 'Sorteren op',
			'subcategories'        => 'Subcategorieën',
			'products_label'       => 'producten',
			'view_product'         => 'Bekijk product',
			'badge_hot'            => 'Tip',
			'badge_soldout'        => 'Uitverkocht',
			'sort_default'         => 'Standaard sortering',
			'sort_popularity'      => 'Sorteren op populariteit',
			'sort_rating'          => 'Sorteren op gemiddelde beoordeling',
			'sort_date'            => 'Sorteren op nieuwste',
			'sort_price_asc'       => 'Prijs: laag naar hoog',
			'sort_price_desc'      => 'Prijs: hoog naar laag',
			'add_to_cart'          => 'Toevoegen aan winkelwagen',
			'added_to_cart'        => 'Toegevoegd',
			'select_options'       => 'Opties selecteren',
			'choose_variation'   => 'Kies eerst een optie',
			'add_failed'         => 'Kon niet worden toegevoegd',
			'read_more'            => 'Bekijk product',
			'out_of_stock'         => 'Uitverkocht',
			'quick_view'           => 'Snel bekijken',
			'wishlist'             => 'Aan verlanglijst toevoegen',
			'compare'              => 'Vergelijken',
			'badge_new'            => 'Nieuw',
			'badge_featured'       => 'Tip',
			'badge_sale'           => 'Sale',
			'load_more'            => 'Meer producten laden',
			'loading'              => 'Laden...',
			'close'                => 'Sluiten',
			'view_full_details'    => 'Bekijk product',
			'sku'                  => 'Artikelnr.:',
			'category_label'       => 'Categorie:',
			'more_options'         => 'meer opties',
			'grid_2'               => '2 kolommen',
			'grid_3'               => '3 kolommen',
			'grid_4'               => '4 kolommen',
			'variant_prefix'       => 'Model ',
			'ring_size_prefix'     => 'Maat ',
			'price_from_prefix'    => 'Vanaf',
			'variants_label'       => 'Uitvoering',
			'qv_availability'      => 'Beschikbaarheid',
			'qv_in_stock'          => 'Op voorraad',
		),
		'pl' => array(
			'widget_category'      => 'Smart Filter Suite',
			'missing_wc'           => 'Smart Filter Suite wymaga zainstalowanego i aktywnego WooCommerce.',
			'missing_elementor'    => 'Smart Filter Suite wymaga zainstalowanego i aktywnego Elementora.',
			'filters'              => 'Filtry',
			'all_filters'          => 'Wszystkie filtry',
			'filter_products'      => 'Filtruj produkty',
			'clear_all'            => 'Wyczyść wszystko',
			'reset_filters'        => 'Resetuj filtry',
			'apply_filters'        => 'Zastosuj filtry',
			'show_results'         => 'Pokaż produkty',
			'search_products'      => 'Szukaj produktów...',
			'search_in_filter'     => 'Szukaj opcji...',
			'categories'           => 'Kategorie',
			'all_categories'       => 'Wszystkie kategorie',
			'all_products'         => 'Wszystkie',
			'filtering_results'    => 'Aktualizowanie produktów...',
			'filter_error_retry'   => 'Nie udało się załadować filtrów. Spróbuj ponownie.',
			'retry'                => 'Ponów',
			'clear_search'         => 'Wyczyść wyszukiwanie',
			'brands'               => 'Marki',
			'tags'                 => 'Tagi',
			'price_range'          => 'Przedział cenowy',
			'min_price'            => 'Min.',
			'max_price'            => 'Maks.',
			'availability'         => 'Dostępność i Promocje',
			'in_stock_only'        => 'Tylko dostępne',
			'on_sale_only'         => 'W promocji',
			'featured_only'        => 'Polecane',
			'rating'               => 'Ocena klientów',
			'and_up'               => 'i więcej',
			'active_filters'       => 'Aktywne filtry:',
			'showing_results'      => 'Wyświetlanie %1$s–%2$s z %3$s wyników',
			'showing_single'       => 'Wyświetlanie %1$s wyników',
			'no_products_title'    => 'Nie znaleziono pasujących produktów',
			'no_products_found'    => 'Nie znaleziono pasujących produktów',
			'no_products_desc'     => 'Zmień lub wyczyść wybrane filtry.',
			'no_products_hint'     => 'Zmień lub wyczyść wybrane filtry.',
			'show_per_page'        => 'Pokaż',
			'show_label'           => 'Pokaż',
			'show_sidebar'         => 'Pokaż filtry',
			'filter_button'        => 'Filtruj',
			'filter_heading'       => 'Filtry',
			'filter_widget_title'  => 'Veltron Smart Filter',
			'archive_widget_title' => 'Veltron Archiwum Produktów',
			'search_placeholder'   => 'Szukaj produktów...',
			'search_in_group'      => 'Szukaj opcji...',
			'price_from'           => 'Od',
			'price_to'             => 'Do',
			'stock_status'         => 'Dostępność i Promocje',
			'sort_by'              => 'Sortuj według',
			'subcategories'        => 'Podkategorie',
			'products_label'       => 'produktów',
			'view_product'         => 'Zobacz produkt',
			'badge_hot'            => 'Hit',
			'badge_soldout'        => 'Wyprzedane',
			'sort_default'         => 'Domyślne sortowanie',
			'sort_popularity'      => 'Sortuj wg popularności',
			'sort_rating'          => 'Sortuj wg średniej oceny',
			'sort_date'            => 'Sortuj od najnowszych',
			'sort_price_asc'       => 'Cena: od najniższej',
			'sort_price_desc'      => 'Cena: od najwyższej',
			'add_to_cart'          => 'Dodaj do koszyka',
			'added_to_cart'        => 'Dodano',
			'select_options'       => 'Wybierz opcje',
			'choose_variation'   => 'Najpierw wybierz opcję',
			'add_failed'         => 'Nie udało się dodać',
			'read_more'            => 'Zobacz produkt',
			'out_of_stock'         => 'Brak w magazynie',
			'quick_view'           => 'Szybki podgląd',
			'wishlist'             => 'Dodaj do ulubionych',
			'compare'              => 'Porównaj',
			'badge_new'            => 'Nowość',
			'badge_featured'       => 'Hit',
			'badge_sale'           => 'Promocja',
			'load_more'            => 'Załaduj więcej',
			'loading'              => 'Ładowanie...',
			'close'                => 'Zamknij',
			'view_full_details'    => 'Zobacz szczegóły',
			'sku'                  => 'SKU:',
			'category_label'       => 'Kategoria:',
			'more_options'         => 'więcej opcji',
			'grid_2'               => '2 kolumny',
			'grid_3'               => '3 kolumny',
			'grid_4'               => '4 kolumny',
			'variant_prefix'       => 'Model ',
			'ring_size_prefix'     => 'Rozm. ',
			'price_from_prefix'    => 'Od',
			'variants_label'       => 'Wariant',
			'qv_availability'      => 'Dostępność',
			'qv_in_stock'          => 'W magazynie',
		),
		'pt' => array(
			'widget_category'      => 'Smart Filter Suite',
			'missing_wc'           => 'O Smart Filter Suite requer o WooCommerce instalado e ativo.',
			'missing_elementor'    => 'O Smart Filter Suite requer o Elementor instalado e ativo.',
			'filters'              => 'Filtros',
			'all_filters'          => 'Todos os filtros',
			'filter_products'      => 'Filtrar produtos',
			'clear_all'            => 'Limpar tudo',
			'reset_filters'        => 'Repor filtros',
			'apply_filters'        => 'Aplicar filtros',
			'show_results'         => 'Ver produtos',
			'search_products'      => 'Pesquisar produtos...',
			'search_in_filter'     => 'Pesquisar opções...',
			'categories'           => 'Categorias',
			'all_categories'       => 'Todas as categorias',
			'all_products'         => 'Tudo',
			'filtering_results'    => 'A atualizar produtos...',
			'filter_error_retry'   => 'Não foi possível carregar os filtros. Tente novamente.',
			'retry'                => 'Tentar novamente',
			'clear_search'         => 'Limpar pesquisa',
			'brands'               => 'Marcas',
			'tags'                 => 'Etiquetas',
			'price_range'          => 'Intervalo de preços',
			'min_price'            => 'Mín.',
			'max_price'            => 'Máx.',
			'availability'         => 'Disponibilidade e Promoções',
			'in_stock_only'        => 'Apenas em stock',
			'on_sale_only'         => 'Em promoção',
			'featured_only'        => 'Destaque',
			'rating'               => 'Avaliação',
			'and_up'               => 'ou mais',
			'active_filters'       => 'Filtros ativos:',
			'showing_results'      => 'A mostrar %1$s–%2$s de %3$s resultados',
			'showing_single'       => 'A mostrar %1$s resultados',
			'no_products_title'    => 'Nenhum produto encontrado',
			'no_products_found'    => 'Nenhum produto encontrado',
			'no_products_desc'     => 'Tente ajustar ou limpar alguns dos filtros selecionados.',
			'no_products_hint'     => 'Tente ajustar ou limpar alguns dos filtros selecionados.',
			'show_per_page'        => 'Mostrar',
			'show_label'           => 'Mostrar',
			'show_sidebar'         => 'Abrir filtros',
			'filter_button'        => 'Filtrar',
			'filter_heading'       => 'Filtros',
			'filter_widget_title'  => 'Veltron Smart Filter',
			'archive_widget_title' => 'Veltron Arquivo de Produtos',
			'search_placeholder'   => 'Pesquisar produtos...',
			'search_in_group'      => 'Pesquisar opções...',
			'price_from'           => 'De',
			'price_to'             => 'Até',
			'stock_status'         => 'Disponibilidade e Promoções',
			'sort_by'              => 'Ordenar por',
			'subcategories'        => 'Subcategorias',
			'products_label'       => 'produtos',
			'view_product'         => 'Ver produto',
			'badge_hot'            => 'Destaque',
			'badge_soldout'        => 'Esgotado',
			'sort_default'         => 'Ordenação padrão',
			'sort_popularity'      => 'Ordenar por popularidade',
			'sort_rating'          => 'Ordenar por classificação média',
			'sort_date'            => 'Ordenar por mais recentes',
			'sort_price_asc'       => 'Preço: menor para maior',
			'sort_price_desc'      => 'Preço: maior para menor',
			'add_to_cart'          => 'Adicionar ao carrinho',
			'added_to_cart'        => 'Adicionado',
			'select_options'       => 'Selecionar opções',
			'choose_variation'   => 'Escolha primeiro uma opção',
			'add_failed'         => 'Não foi possível adicionar',
			'read_more'            => 'Ver produto',
			'out_of_stock'         => 'Esgotado',
			'quick_view'           => 'Vista rápida',
			'wishlist'             => 'Adicionar aos favoritos',
			'compare'              => 'Comparar',
			'badge_new'            => 'Novo',
			'badge_featured'       => 'Top',
			'badge_sale'           => 'Promo',
			'load_more'            => 'Carregar mais produtos',
			'loading'              => 'A carregar...',
			'close'                => 'Fechar',
			'view_full_details'    => 'Ver detalhes',
			'sku'                  => 'REF:',
			'category_label'       => 'Categoria:',
			'more_options'         => 'mais opções',
			'grid_2'               => '2 colunas',
			'grid_3'               => '3 colunas',
			'grid_4'               => '4 colunas',
			'variant_prefix'       => 'Modelo ',
			'ring_size_prefix'     => 'Tam. ',
			'price_from_prefix'    => 'Desde',
			'variants_label'       => 'Opções',
			'qv_availability'      => 'Disponibilidade',
			'qv_in_stock'          => 'Em stock',
		),
		'fa' => array(
			'widget_category'      => 'فروشگاه‌ساز و فیلتر هوشمند',
			'missing_wc'           => 'برای استفاده از مجموعه فیلتر هوشمند، لطفاً ابتدا افزونه ووکامرس (WooCommerce) را نصب و فعال کنید.',
			'missing_elementor'    => 'برای استفاده از مجموعه فیلتر هوشمند، لطفاً ابتدا افزونه المنتور (Elementor) را نصب و فعال کنید.',
			'filters'              => 'فیلترها',
			'all_filters'          => 'همه فیلترها',
			'filter_products'      => 'فیلتر محصولات',
			'clear_all'            => 'پاک کردن همه',
			'reset_filters'        => 'حذف همه فیلترها',
			'apply_filters'        => 'اعمال فیلتر',
			'show_results'         => 'مشاهده محصولات',
			'search_products'      => 'جستجوی نام، مدل یا ویژگی...',
			'search_in_filter'     => 'جستجو در گزینه‌ها...',
			'categories'           => 'دسته‌بندی‌ها',
			'all_categories'       => 'همه دسته‌بندی‌ها',
			'all_products'         => 'همه محصولات',
			'filtering_results'    => 'در حال به‌روزرسانی نتایج...',
			'filter_error_retry'   => 'خطا در بارگذاری فیلترها. لطفاً دوباره تلاش کنید.',
			'retry'                => 'تلاش مجدد',
			'clear_search'         => 'پاک کردن جستجو',
			'brands'               => 'برندها',
			'tags'                 => 'برچسب‌ها',
			'price_range'          => 'محدوده قیمت',
			'min_price'            => 'حداقل قیمت',
			'max_price'            => 'حداکثر قیمت',
			'availability'         => 'موجودی و تخفیف',
			'in_stock_only'        => 'فقط کالاهای موجود',
			'on_sale_only'         => 'فقط کالاهای تخفیف‌دار',
			'featured_only'        => 'پیشنهاد ویژه',
			'rating'               => 'امتیاز خریداران',
			'and_up'               => 'به بالا',
			'active_filters'       => 'فیلترهای فعال:',
			'showing_results'      => 'نمایش %1$s–%2$s از %3$s محصول',
			'showing_single'       => 'نمایش %1$s محصول',
			'no_products_title'    => 'محصولی با این مشخصات پیدا نشد',
			'no_products_found'    => 'محصولی با این مشخصات پیدا نشد',
			'no_products_desc'     => 'پیشنهاد می‌کنیم برخی از فیلترهای انتخاب‌شده را تغییر دهید یا پاک کنید.',
			'no_products_hint'     => 'پیشنهاد می‌کنیم برخی از فیلترهای انتخاب‌شده را تغییر دهید یا پاک کنید.',
			'show_per_page'        => 'نمایش:',
			'show_label'           => 'نمایش',
			'show_sidebar'         => 'باز کردن پنل فیلتر',
			'filter_button'        => 'فیلتر',
			'filter_heading'       => 'فیلتر هوشمند محصولات',
			'filter_widget_title'  => 'فیلتر هوشمند ولترون (Veltron Smart Filter)',
			'archive_widget_title' => 'آرشیو محصولات ولترون (Veltron Archive)',
			'search_placeholder'   => 'جستجوی نام، مدل یا ویژگی...',
			'search_in_group'      => 'جستجو در گزینه‌ها...',
			'price_from'           => 'از',
			'price_to'             => 'تا',
			'stock_status'         => 'موجودی و تخفیف',
			'sort_by'              => 'مرتب‌سازی',
			'subcategories'        => 'زیردسته‌ها',
			'products_label'       => 'محصول',
			'view_product'         => 'مشاهده محصول',
			'badge_hot'            => 'ویژه',
			'badge_soldout'        => 'ناموجود',
			'sort_default'         => 'مرتب‌سازی پیش‌فرض',
			'sort_popularity'      => 'پرفروش‌ترین',
			'sort_rating'          => 'بالاترین امتیاز',
			'sort_date'            => 'جدیدترین محصولات',
			'sort_price_asc'       => 'ارزان‌ترین به گران‌ترین',
			'sort_price_desc'      => 'گران‌ترین به ارزان‌ترین',
			'add_to_cart'          => 'افزودن به سبد خرید',
			'added_to_cart'        => 'به سبد اضافه شد',
			'select_options'       => 'انتخاب گزینه‌ها',
			'choose_variation'   => 'لطفاً ابتدا یک گزینه را انتخاب کنید',
			'add_failed'         => 'امکان افزودن وجود نداشت',
			'read_more'            => 'مشاهده محصول',
			'out_of_stock'         => 'ناموجود',
			'quick_view'           => 'مشاهده سریع',
			'wishlist'             => 'افزودن به علاقه‌مندی‌ها',
			'compare'              => 'مقایسه محصول',
			'badge_new'            => 'جدید',
			'badge_featured'       => 'ویژه',
			'badge_sale'           => 'تخفیف',
			'load_more'            => 'نمایش محصولات بیشتر',
			'loading'              => 'در حال بارگذاری...',
			'close'                => 'بستن',
			'view_full_details'    => 'مشاهده کامل محصول',
			'sku'                  => 'کد کالا:',
			'category_label'       => 'دسته‌بندی:',
			'more_options'         => 'گزینه دیگر',
			'grid_2'               => 'نمایش ۲ ستونه',
			'grid_3'               => 'نمایش ۳ ستونه',
			'grid_4'               => 'نمایش ۴ ستونه',
			'variant_prefix'       => 'طرح ',
			'ring_size_prefix'     => 'سایز ',
			'price_from_prefix'    => 'از',
			'variants_label'       => 'انتخاب مدل / سایز',
			'qv_availability'      => 'وضعیت موجودی',
			'qv_in_stock'          => 'موجود در انبار',
			'order_now'            => 'سفارش آنلاین',
			'add_item'             => '+ افزودن',
			'fresh_badge'          => 'تازه',
		),
		'ar' => array(
			'widget_category'      => 'مجموعة الفلترة الذكية',
			'missing_wc'           => 'تتطلب مجموعة الفلترة الذكية تثبيت وتفعيل ووكومرس.',
			'missing_elementor'    => 'تتطلب مجموعة الفلترة الذكية تثبيت وتفعيل إليمنتور.',
			'filters'              => 'التصفية',
			'all_filters'          => 'جميع الفلاتر',
			'filter_products'      => 'تصفية المنتجات',
			'clear_all'            => 'مسح الكل',
			'reset_filters'        => 'إعادة تعيين الفلاتر',
			'apply_filters'        => 'تطبيق',
			'show_results'         => 'عرض المنتجات',
			'search_products'      => 'ابحث في المنتجات...',
			'search_in_filter'     => 'بحث سريع...',
			'categories'           => 'التصنيفات',
			'all_categories'       => 'كل التصنيفات',
			'all_products'         => 'الكل',
			'filtering_results'    => 'جاري تحديث النتائج...',
			'filter_error_retry'   => 'تعذر تحديث النتائج. حاول مرة أخرى.',
			'retry'                => 'إعادة المحاولة',
			'clear_search'         => 'مسح البحث',
			'brands'               => 'العلامات التجارية',
			'tags'                 => 'الوسوم',
			'price_range'          => 'نطاق السعر',
			'min_price'            => 'من',
			'max_price'            => 'إلى',
			'availability'         => 'التوفر والعروض',
			'in_stock_only'        => 'المتوفر فقط',
			'on_sale_only'         => 'العروض فقط',
			'featured_only'        => 'مميز',
			'rating'               => 'التقييم',
			'and_up'               => 'فأكثر',
			'active_filters'       => 'الفلاتر النشطة:',
			'showing_results'      => 'عرض %1$s–%2$s من أصل %3$s منتج',
			'showing_single'       => 'عرض %1$s منتج',
			'no_products_title'    => 'لم يتم العثور على منتجات مطابقة',
			'no_products_found'    => 'لم يتم العثور على منتجات مطابقة',
			'no_products_desc'     => 'يرجى تعديل الفلاتر المحددة أو مسحها.',
			'no_products_hint'     => 'يرجى تعديل الفلاتر المحددة أو مسحها.',
			'show_per_page'        => 'عرض:',
			'show_label'           => 'عرض',
			'show_sidebar'         => 'إظهار الفلاتر',
			'filter_button'        => 'تصفية',
			'filter_heading'       => 'تصفية المنتجات',
			'filter_widget_title'  => 'فلتر فلترون الذكي',
			'archive_widget_title' => 'أرشيف منتجات فلترون',
			'search_placeholder'   => 'ابحث في المنتجات...',
			'search_in_group'      => 'بحث سريع...',
			'price_from'           => 'من',
			'price_to'             => 'إلى',
			'stock_status'         => 'التوفر والعروض',
			'sort_by'              => 'ترتيب حسب',
			'subcategories'        => 'التصنيفات الفرعية',
			'products_label'       => 'منتج',
			'view_product'         => 'عرض المنتج',
			'badge_hot'            => 'مختار',
			'badge_soldout'        => 'غير متوفر',
			'sort_default'         => 'الترتيب الافتراضي',
			'sort_popularity'      => 'الأكثر مبيعاً',
			'sort_rating'          => 'الأعلى تقييماً',
			'sort_date'            => 'الأحدث',
			'sort_price_asc'       => 'السعر: من الأقل للأعلى',
			'sort_price_desc'      => 'السعر: من الأعلى للأقل',
			'add_to_cart'          => 'إضافة إلى السلة',
			'added_to_cart'        => 'تمت الإضافة',
			'select_options'       => 'تحديد الخيارات',
			'choose_variation'   => 'الرجاء اختيار خيار أولاً',
			'add_failed'         => 'تعذرت الإضافة',
			'read_more'            => 'عرض المنتج',
			'out_of_stock'         => 'غير متوفر',
			'quick_view'           => 'معاينة سريعة',
			'wishlist'             => 'إضافة للمفضلة',
			'compare'              => 'مقارنة',
			'badge_new'            => 'جديد',
			'badge_featured'       => 'مختار',
			'badge_sale'           => 'تخفيض',
			'load_more'            => 'تحميل المزيد',
			'loading'              => 'جاري التحميل...',
			'close'                => 'إغلاق',
			'view_full_details'    => 'التفاصيل الكاملة',
			'sku'                  => 'الرمز:',
			'category_label'       => 'التصنيف:',
			'more_options'         => 'خيارات إضافية',
			'grid_2'               => 'عمودين',
			'grid_3'               => '3 أعمدة',
			'grid_4'               => '4 أعمدة',
			'variant_prefix'       => 'نمط ',
			'ring_size_prefix'     => 'مقاس ',
			'price_from_prefix'    => 'من',
			'variants_label'       => 'الخيارات',
			'qv_availability'      => 'التوفر',
			'qv_in_stock'          => 'متوفر',
			'order_now'            => 'اطلب الآن',
			'add_item'             => '+ أضف',
			'fresh_badge'          => 'طازج',
		),
		'tr' => array(
			'widget_category'      => 'Akıllı Filtre Paketi',
			'missing_wc'           => 'Akıllı Filtre Paketi için WooCommerce gereklidir.',
			'missing_elementor'    => 'Akıllı Filtre Paketi için Elementor gereklidir.',
			'filters'              => 'Filtreler',
			'all_filters'          => 'Tüm Filtreler',
			'filter_products'      => 'Ürünleri Filtrele',
			'clear_all'            => 'Tümünü Temizle',
			'reset_filters'        => 'Filtreleri Sıfırla',
			'apply_filters'        => 'Uygula',
			'show_results'         => 'Ürünleri Göster',
			'search_products'      => 'Ürünlerde ara...',
			'search_in_filter'     => 'Seçeneklerde ara...',
			'categories'           => 'Kategoriler',
			'all_categories'       => 'Tüm Kategoriler',
			'all_products'         => 'Tümü',
			'filtering_results'    => 'Ürünler güncelleniyor...',
			'filter_error_retry'   => 'Filtreler yüklenemedi. Lütfen tekrar deneyin.',
			'retry'                => 'Tekrar Dene',
			'clear_search'         => 'Aramayı temizle',
			'brands'               => 'Markalar',
			'tags'                 => 'Etiketler',
			'price_range'          => 'Fiyat Aralığı',
			'min_price'            => 'En Az',
			'max_price'            => 'En Çok',
			'availability'         => 'Stok & İndirim',
			'in_stock_only'        => 'Sadece Stoktakiler',
			'on_sale_only'         => 'İndirimli Ürünler',
			'featured_only'        => 'Özel',
			'rating'               => 'Değerlendirme',
			'and_up'               => 've üzeri',
			'active_filters'       => 'Aktif Filtreler:',
			'showing_results'      => '%3$s üründen %1$s–%2$s arası gösteriliyor',
			'showing_single'       => '%1$s ürün gösteriliyor',
			'no_products_title'    => 'Eşleşen ürün bulunamadı',
			'no_products_found'    => 'Eşleşen ürün bulunamadı',
			'no_products_desc'     => 'Lütfen seçili filtreleri değiştirin veya temizleyin.',
			'no_products_hint'     => 'Lütfen seçili filtreleri değiştirin veya temizleyin.',
			'show_per_page'        => 'Göster:',
			'show_label'           => 'Göster',
			'show_sidebar'         => 'Filtreleri Aç',
			'filter_button'        => 'Filtre',
			'filter_heading'       => 'Filtreler',
			'filter_widget_title'  => 'Veltron Akıllı Filtre',
			'archive_widget_title' => 'Veltron Ürün Arşivi',
			'search_placeholder'   => 'Ürünlerde ara...',
			'search_in_group'      => 'Seçeneklerde ara...',
			'price_from'           => 'En Az',
			'price_to'             => 'En Çok',
			'stock_status'         => 'Stok & İndirim',
			'sort_by'              => 'Sıralama',
			'subcategories'        => 'Alt Kategoriler',
			'products_label'       => 'ürün',
			'view_product'         => 'Ürünü İncele',
			'badge_hot'            => 'Özel',
			'badge_soldout'        => 'Tükendi',
			'sort_default'         => 'Varsayılan sıralama',
			'sort_popularity'      => 'En çok satanlar',
			'sort_rating'          => 'En yüksek puanlılar',
			'sort_date'            => 'En yeniler',
			'sort_price_asc'       => 'Fiyat: düşükten yükseğe',
			'sort_price_desc'      => 'Fiyat: yüksekten düşüğe',
			'add_to_cart'          => 'Sepete Ekle',
			'added_to_cart'        => 'Eklendi',
			'select_options'       => 'Seçenekleri Gör',
			'choose_variation'   => 'Önce bir seçenek belirleyin',
			'add_failed'         => 'Eklenemedi',
			'read_more'            => 'Ürünü İncele',
			'out_of_stock'         => 'Tükendi',
			'quick_view'           => 'Hızlı Bakış',
			'wishlist'             => 'Favorilere Ekle',
			'compare'              => 'Karşılaştır',
			'badge_new'            => 'Yeni',
			'badge_featured'       => 'Özel',
			'badge_sale'           => 'İndirim',
			'load_more'            => 'Daha Fazla Göster',
			'loading'              => 'Yükleniyor...',
			'close'                => 'Kapat',
			'view_full_details'    => 'Ürüne Git',
			'sku'                  => 'Stok Kodu:',
			'category_label'       => 'Kategori:',
			'more_options'         => 'seçenek daha',
			'grid_2'               => '2 Sütun',
			'grid_3'               => '3 Sütun',
			'grid_4'               => '4 Sütun',
			'variant_prefix'       => 'Model ',
			'ring_size_prefix'     => 'Ölçü ',
			'price_from_prefix'    => 'Başlangıç:',
			'variants_label'       => 'Seçenekler',
			'qv_availability'      => 'Stok Durumu',
			'qv_in_stock'          => 'Stokta Var',
			'order_now'            => 'Sipariş Ver',
			'add_item'             => '+ Ekle',
			'fresh_badge'          => 'Taze',
		),
	);

	/**
	 * WooCommerce core string bridge for any other WordPress locale (SV, DA, CS, RO, HU, EL, RU, JA, etc.).
	 *
	 * @var array<string, string>
	 */
	private static $wc_core_fallbacks = array(
		'filters'         => 'Filter',
		'filter_button'   => 'Filter',
		'filter_heading'  => 'Filter',
		'categories'      => 'Categories',
		'tags'            => 'Tags',
		'price_range'     => 'Filter by price',
		'in_stock_only'   => 'In stock',
		'on_sale_only'    => 'On sale',
		'rating'          => 'Average rating',
		'sort_default'    => 'Default sorting',
		'sort_popularity' => 'Sort by popularity',
		'sort_rating'     => 'Sort by average rating',
		'sort_date'       => 'Sort by latest',
		'sort_price_asc'  => 'Sort by price: low to high',
		'sort_price_desc' => 'Sort by price: high to low',
		'add_to_cart'     => 'Add to cart',
		'select_options'  => 'Select options',
		'read_more'       => 'Read more',
		'view_product'    => 'View product',
		'out_of_stock'    => 'Out of stock',
		'badge_sale'      => 'Sale!',
		'close'           => 'Close',
		'sku'             => 'SKU:',
		'qv_in_stock'     => 'In stock',
	);

	/**
	 * Canonical Facet Group Labels across languages (merges L_FARBEN, FARBEN, Couleurs, Color, رنگ, etc.).
	 *
	 * @var array<string, array<string, string>>
	 */
	private static $canonical_facet_labels = array(
		'color'            => array( 'de' => 'Farbe', 'fr' => 'Couleur', 'en' => 'Color', 'it' => 'Colore', 'es' => 'Color', 'nl' => 'Kleur', 'pl' => 'Kolor', 'pt' => 'Cor', 'fa' => 'رنگ', 'ar' => 'اللون', 'tr' => 'Renk' ),
		'material'         => array( 'de' => 'Material', 'fr' => 'Matière', 'en' => 'Material', 'it' => 'Materiale', 'es' => 'Material', 'nl' => 'Materiaal', 'pl' => 'Materiał', 'pt' => 'Material', 'fa' => 'جنس و متریال', 'ar' => 'الخامة', 'tr' => 'Materyal' ),
		'purity'           => array( 'de' => 'Feingehalt', 'fr' => 'Titrage & Carats', 'en' => 'Metal Purity', 'it' => 'Titolo / Carati', 'es' => 'Pureza / Quilates', 'nl' => 'Karaat & Gehalte', 'pl' => 'Próba kruszcu', 'pt' => 'Quilates', 'fa' => 'عیار فلز', 'ar' => 'العيار', 'tr' => 'Ayar' ),
		'style'            => array( 'de' => 'Schmuck- & Kettenstil', 'fr' => 'Style de bijou & maille', 'en' => 'Jewelry & Chain Style', 'it' => 'Stile gioiello', 'es' => 'Estilo de joya', 'nl' => 'Sieraad- & kettingstijl', 'pl' => 'Styl biżuterii', 'pt' => 'Estilo de joia', 'fa' => 'مدل زنجیر و جواهر', 'ar' => 'نمط المجوهرات', 'tr' => 'Takı & Zincir Stili' ),
		'motif'            => array( 'de' => 'Motiv & Design', 'fr' => 'Motif & Symbole', 'en' => 'Motif & Design', 'it' => 'Motivo & Design', 'es' => 'Motivo y Diseño', 'nl' => 'Motief & Design', 'pl' => 'Motyw', 'pt' => 'Motivo', 'fa' => 'طرح و نماد', 'ar' => 'التصميم', 'tr' => 'Motif' ),
		'stone'            => array( 'de' => 'Steinbesatz', 'fr' => 'Pierre & Sertissage', 'en' => 'Gemstone', 'it' => 'Pietra', 'es' => 'Piedra preciosa', 'nl' => 'Steen & Zetting', 'pl' => 'Kamień', 'pt' => 'Pedra', 'fa' => 'نگین و سنگ', 'ar' => 'الحجر', 'tr' => 'Taş Cinsi' ),
		'finish'           => array( 'de' => 'Oberfläche', 'fr' => 'Finition', 'en' => 'Finish & Plating', 'it' => 'Finitura', 'es' => 'Acabado', 'nl' => 'Afwerking', 'pl' => 'Wykończenie', 'pt' => 'Acabamento', 'fa' => 'روکش و پرداخت', 'ar' => 'الطلاء', 'tr' => 'Kaplama' ),
		'ring_size'        => array( 'de' => 'Ringgröße', 'fr' => 'Taille de bague', 'en' => 'Ring Size', 'it' => 'Misura anello', 'es' => 'Talla de anillo', 'nl' => 'Ringmaat', 'pl' => 'Rozmiar pierścionka', 'pt' => 'Tamanho do anel', 'fa' => 'سایز حلقه', 'ar' => 'مقاس الخاتم', 'tr' => 'Yüzük Ölçüsü' ),
		'length'           => array( 'de' => 'Länge', 'fr' => 'Longueur', 'en' => 'Length', 'it' => 'Lunghezza', 'es' => 'Longitud', 'nl' => 'Lengte', 'pl' => 'Długość', 'pt' => 'Comprimento', 'fa' => 'طول زنجیر / بند', 'ar' => 'الطول', 'tr' => 'Uzunluk' ),
		'diameter'         => array( 'de' => 'Breite & Ø', 'fr' => 'Largeur & Ø', 'en' => 'Width & Diameter', 'it' => 'Larghezza & Ø', 'es' => 'Ancho y Ø', 'nl' => 'Breedte & Ø', 'pl' => 'Szerokość', 'pt' => 'Largura', 'fa' => 'پهنا / قطر', 'ar' => 'العرض / القطر', 'tr' => 'Genişlik / Çap' ),
		'water_resistance' => array( 'de' => 'Wasserdichtigkeit', 'fr' => 'Étanchéité', 'en' => 'Water Resistance', 'it' => 'Impermeabilità', 'es' => 'Resistencia al agua', 'nl' => 'Waterdichtheid', 'pl' => 'Wodoszczelność', 'pt' => 'Resistência à água', 'fa' => 'مقاومت در برابر آب', 'ar' => 'مقاومة الماء', 'tr' => 'Su Geçirmezlik' ),
		'gender'           => array( 'de' => 'Zielgruppe', 'fr' => 'Genre', 'en' => 'Gender', 'it' => 'Genere', 'es' => 'Género', 'nl' => 'Doelgroep', 'pl' => 'Płeć', 'pt' => 'Género', 'fa' => 'مناسب برای', 'ar' => 'الفئة', 'tr' => 'Cinsiyet' ),
		'size'             => array( 'de' => 'Größe', 'fr' => 'Taille', 'en' => 'Size', 'it' => 'Taglia', 'es' => 'Talla', 'nl' => 'Maat', 'pl' => 'Rozmiar', 'pt' => 'Tamanho', 'fa' => 'سایز', 'ar' => 'المقاس', 'tr' => 'Beden' ),
		// Grocery & Supermarket facets
		'diet'             => array( 'de' => 'Ernährung & Siegel', 'fr' => 'Régime & Labels', 'en' => 'Dietary & Quality', 'it' => 'Dieta & Certificazioni', 'es' => 'Dieta y Calidad', 'nl' => 'Dieet & Keurmerk', 'pl' => 'Dieta i Jakość', 'pt' => 'Dieta e Selos', 'fa' => 'رژیم و ویژگی غذایی', 'ar' => 'النظام الغذائي', 'tr' => 'Beslenme & Sertifika' ),
		'pack_weight'      => array( 'de' => 'Gewicht / Packung', 'fr' => 'Poids / Format', 'en' => 'Pack Size & Weight', 'it' => 'Peso / Formato', 'es' => 'Peso / Formato', 'nl' => 'Gewicht / Inhoud', 'pl' => 'Waga / Opakowanie', 'pt' => 'Peso / Embalagem', 'fa' => 'وزن / بسته‌بندی', 'ar' => 'الوزن / الحجم', 'tr' => 'Ağırlık / Paket' ),
		'origin'           => array( 'de' => 'Herkunft', 'fr' => 'Origine', 'en' => 'Origin', 'it' => 'Origine', 'es' => 'Origen', 'nl' => 'Herkomst', 'pl' => 'Pochodzenie', 'pt' => 'Origem', 'fa' => 'مبدا / کشور سازنده', 'ar' => 'بلد المنشأ', 'tr' => 'Menşei' ),
		// Restaurant / Cafe / Fast Food facets
		'spice_level'      => array( 'de' => 'Schärfegrad', 'fr' => 'Niveau d’épices', 'en' => 'Spice Level', 'it' => 'Piccantezza', 'es' => 'Nivel de picante', 'nl' => 'Pittigheid', 'pl' => 'Ostrość', 'pt' => 'Nível de picância', 'fa' => 'میزان تندی', 'ar' => 'مستوى الحرارة', 'tr' => 'Acılık Seviyesi' ),
		'course'           => array( 'de' => 'Gang / Menütyp', 'fr' => 'Catégorie du plat', 'en' => 'Menu Course', 'it' => 'Portata', 'es' => 'Tipo de plato', 'nl' => 'Gerecht', 'pl' => 'Rodzaj dania', 'pt' => 'Prato', 'fa' => 'نوع وعده / سرو', 'ar' => 'نوع الطبق', 'tr' => 'Menü Türü' ),
		// Perfume & Fragrance facets
		'olfactive'        => array( 'de' => 'Duftfamilie', 'fr' => 'Famille olfactive', 'en' => 'Fragrance Family', 'it' => 'Famiglia olfattiva', 'es' => 'Familia olfativa', 'nl' => 'Geurfamilie', 'pl' => 'Rodzina zapachowa', 'pt' => 'Família olfativa', 'fa' => 'طبع و گروه بویایی', 'ar' => 'العائلة العطرية', 'tr' => 'Koku Ailesi' ),
		'concentration'    => array( 'de' => 'Konzentration', 'fr' => 'Concentration', 'en' => 'Concentration', 'it' => 'Concentrazione', 'es' => 'Concentración', 'nl' => 'Concentratie', 'pl' => 'Koncentracja', 'pt' => 'Concentração', 'fa' => 'غلظت عطر', 'ar' => 'التركيز', 'tr' => 'Konsantrasyon' ),
		'notes'            => array( 'de' => 'Duftnoten', 'fr' => 'Notes olfactives', 'en' => 'Key Notes', 'it' => 'Note olfattive', 'es' => 'Notas olfativas', 'nl' => 'Geurnoten', 'pl' => 'Nuty zapachowe', 'pt' => 'Notas olfativas', 'fa' => 'نت‌های بویایی', 'ar' => 'النوتات العطرية', 'tr' => 'Koku Notaları' ),
		'volume'           => array( 'de' => 'Flakon-Größe', 'fr' => 'Contenance', 'en' => 'Bottle Volume', 'it' => 'Formato', 'es' => 'Volumen', 'nl' => 'Inhoud', 'pl' => 'Pojemność', 'pt' => 'Volume', 'fa' => 'حجم عطر', 'ar' => 'الحجم', 'tr' => 'Hacim' ),
		// Lighters, Vape & Pods facets
		'nicotine'         => array( 'de' => 'Nikotinstärke', 'fr' => 'Taux de nicotine', 'en' => 'Nicotine Strength', 'it' => 'Nicotina', 'es' => 'Nicotina', 'nl' => 'Nicotinegehalte', 'pl' => 'Nikotyna', 'pt' => 'Nicotina', 'fa' => 'میزان نیکوتین', 'ar' => 'تركيز النيكوتين', 'tr' => 'Nikotin Oranı' ),
		'battery_mah'      => array( 'de' => 'Akkukapazität', 'fr' => 'Batterie (mAh)', 'en' => 'Battery (mAh)', 'it' => 'Batteria (mAh)', 'es' => 'Batería (mAh)', 'nl' => 'Batterij (mAh)', 'pl' => 'Bateria (mAh)', 'pt' => 'Bateria (mAh)', 'fa' => 'ظرفیت باتری (mAh)', 'ar' => 'سعة البطارية', 'tr' => 'Batarya (mAh)' ),
		'resistance'       => array( 'de' => 'Widerstand (Ohm)', 'fr' => 'Résistance (Ohm)', 'en' => 'Coil Resistance', 'it' => 'Resistenza (Ohm)', 'es' => 'Resistencia (Ohm)', 'nl' => 'Weerstand (Ohm)', 'pl' => 'Oporność (Ohm)', 'pt' => 'Resistência (Ohm)', 'fa' => 'مقاومت کویل (Ohm)', 'ar' => 'مقاومة الكويل', 'tr' => 'Coil Direnci' ),
		'puff_count'       => array( 'de' => 'Züge (Puffs)', 'fr' => 'Bouffées (Puffs)', 'en' => 'Puff Capacity', 'it' => 'Tiri (Puffs)', 'es' => 'Caladas (Puffs)', 'nl' => 'Trekjes (Puffs)', 'pl' => 'Zaciągnięcia (Puffs)', 'pt' => 'Tragos (Puffs)', 'fa' => 'تعداد پاف', 'ar' => 'عدد السحبات', 'tr' => 'Çekim Sayısı (Puff)' ),
		'flame_type'       => array( 'de' => 'Flammen- & Zündart', 'fr' => 'Type de flamme', 'en' => 'Flame & Ignition', 'it' => 'Tipo di fiamma', 'es' => 'Tipo de llama', 'nl' => 'Vlamtype', 'pl' => 'Rodzaj płomienia', 'pt' => 'Tipo de chama', 'fa' => 'نوع شعله و فندک', 'ar' => 'نوع الشعلة', 'tr' => 'Alev Türü' ),
		'eliquid_ratio'    => array( 'de' => 'VG/PG-Verhältnis', 'fr' => 'Ratio VG/PG', 'en' => 'VG/PG Ratio', 'it' => 'Rapporto VG/PG', 'es' => 'Proporción VG/PG', 'nl' => 'VG/PG-verhouding', 'pl' => 'Proporcja VG/PG', 'pt' => 'Proporção VG/PG', 'fa' => 'نسبت VG/PG', 'ar' => 'نسبة VG/PG', 'tr' => 'VG/PG Oranı' ),
	);

	/**
	 * Canonical Smart Value Labels across languages.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static $canonical_term_labels = array(
		// Colors
		'gold'             => array( 'de' => 'Goldfarben', 'fr' => 'Doré / Or', 'en' => 'Gold', 'it' => 'Oro', 'es' => 'Dorado', 'nl' => 'Goudkleurig', 'pl' => 'Złoty', 'pt' => 'Dourado', 'fa' => 'طلایی', 'ar' => 'ذهبي', 'tr' => 'Altın', 'hex' => '#d4af37' ),
		'silver'           => array( 'de' => 'Silberfarben', 'fr' => 'Argenté', 'en' => 'Silver', 'it' => 'Argento', 'es' => 'Plateado', 'nl' => 'Zilverkleurig', 'pl' => 'Srebrny', 'pt' => 'Prateado', 'fa' => 'نقره‌ای', 'ar' => 'فضي', 'tr' => 'Gümüş', 'hex' => '#c8ccd0' ),
		'rosegold'         => array( 'de' => 'Roségold', 'fr' => 'Or rose', 'en' => 'Rose Gold', 'it' => 'Oro rosa', 'es' => 'Oro rosa', 'nl' => 'Roségoud', 'pl' => 'Różowe złoto', 'pt' => 'Ouro rosa', 'fa' => 'رزگلد', 'ar' => 'روز غولد', 'tr' => 'Roze Altın', 'hex' => '#d89b88' ),
		'black'            => array( 'de' => 'Schwarz', 'fr' => 'Noir', 'en' => 'Black', 'it' => 'Nero', 'es' => 'Negro', 'nl' => 'Zwart', 'pl' => 'Czarny', 'pt' => 'Preto', 'fa' => 'مشکی', 'ar' => 'أسود', 'tr' => 'Siyah', 'hex' => '#18181b' ),
		'white'            => array( 'de' => 'Weiß', 'fr' => 'Blanc', 'en' => 'White', 'it' => 'Bianco', 'es' => 'Blanco', 'nl' => 'Wit', 'pl' => 'Biały', 'pt' => 'Branco', 'fa' => 'سفید', 'ar' => 'أبيض', 'tr' => 'Beyaz', 'hex' => '#ffffff' ),
		'red'              => array( 'de' => 'Rot', 'fr' => 'Rouge', 'en' => 'Red', 'it' => 'Rosso', 'es' => 'Rojo', 'nl' => 'Rood', 'pl' => 'Czerwony', 'pt' => 'Vermelho', 'fa' => 'قرمز / یاقوتی', 'ar' => 'أحمر', 'tr' => 'Kırmızı', 'hex' => '#dc2626' ),
		'blue'             => array( 'de' => 'Blau', 'fr' => 'Bleu', 'en' => 'Blue', 'it' => 'Blu', 'es' => 'Azul', 'nl' => 'Blauw', 'pl' => 'Niebieski', 'pt' => 'Azul', 'fa' => 'آبی', 'ar' => 'أزرق', 'tr' => 'Mavi', 'hex' => '#2563eb' ),
		'navy'             => array( 'de' => 'Dunkelblau', 'fr' => 'Bleu marine', 'en' => 'Navy Blue', 'it' => 'Blu scuro', 'es' => 'Azul marino', 'nl' => 'Donkerblauw', 'pl' => 'Granatowy', 'pt' => 'Azul-marinho', 'fa' => 'سرمه‌ای', 'ar' => 'كحلي', 'tr' => 'Lacivert', 'hex' => '#1e3a5f' ),
		'turquoise'        => array( 'de' => 'Türkis', 'fr' => 'Turquoise', 'en' => 'Turquoise', 'it' => 'Turchese', 'es' => 'Turquesa', 'nl' => 'Turkoois', 'pl' => 'Turkusowy', 'pt' => 'Turquesa', 'fa' => 'فیروزه‌ای', 'ar' => 'فيروزي', 'tr' => 'Turkuaz', 'hex' => '#06b6d4' ),
		'green'            => array( 'de' => 'Grün', 'fr' => 'Vert', 'en' => 'Green', 'it' => 'Verde', 'es' => 'Verde', 'nl' => 'Groen', 'pl' => 'Zielony', 'pt' => 'Verde', 'fa' => 'سبز', 'ar' => 'أخضر', 'tr' => 'Yeşil', 'hex' => '#16a34a' ),
		'pink'             => array( 'de' => 'Rosa / Pink', 'fr' => 'Rose', 'en' => 'Pink', 'it' => 'Rosa', 'es' => 'Rosa', 'nl' => 'Roze', 'pl' => 'Różowy', 'pt' => 'Rosa', 'fa' => 'صورتی', 'ar' => 'وردي', 'tr' => 'Pembe', 'hex' => '#f472b6' ),
		'purple'           => array( 'de' => 'Lila / Violett', 'fr' => 'Violet', 'en' => 'Purple', 'it' => 'Viola', 'es' => 'Violeta', 'nl' => 'Paars', 'pl' => 'Fioletowy', 'pt' => 'Roxo', 'fa' => 'بنفش', 'ar' => 'بنفسجي', 'tr' => 'Mor', 'hex' => '#7c3aed' ),
		'grey'             => array( 'de' => 'Grau / Anthrazit', 'fr' => 'Gris / Anthracite', 'en' => 'Grey', 'it' => 'Grigio', 'es' => 'Gris', 'nl' => 'Grijs', 'pl' => 'Szary', 'pt' => 'Cinzento', 'fa' => 'خاکستری / طوسی', 'ar' => 'رمادي', 'tr' => 'Gri', 'hex' => '#71717a' ),
		'brown'            => array( 'de' => 'Braun', 'fr' => 'Marron / Brun', 'en' => 'Brown', 'it' => 'Marrone', 'es' => 'Marrón', 'nl' => 'Bruin', 'pl' => 'Brązowy', 'pt' => 'Castanho', 'fa' => 'قهوه‌ای', 'ar' => 'بني', 'tr' => 'Kahverengi', 'hex' => '#6f4e37' ),
		'beige'            => array( 'de' => 'Beige / Creme', 'fr' => 'Beige / Crème', 'en' => 'Beige', 'it' => 'Beige', 'es' => 'Beige', 'nl' => 'Beige', 'pl' => 'Beżowy', 'pt' => 'Bege', 'fa' => 'بژ / کرم', 'ar' => 'بيج', 'tr' => 'Bej', 'hex' => '#dfd3be' ),
		'champagne'        => array( 'de' => 'Champagner', 'fr' => 'Champagne', 'en' => 'Champagne', 'it' => 'Champagne', 'es' => 'Champán', 'nl' => 'Champagne', 'pl' => 'Szampański', 'pt' => 'Champanhe', 'fa' => 'شامپاینی', 'ar' => 'شامبانيا', 'tr' => 'Şampanya', 'hex' => '#e5d3b3' ),
		'bronze'           => array( 'de' => 'Bronze / Kupfer', 'fr' => 'Bronze / Cuivré', 'en' => 'Bronze', 'it' => 'Bronzo', 'es' => 'Bronce', 'nl' => 'Brons', 'pl' => 'Brąz / Miedź', 'pt' => 'Bronze', 'fa' => 'برنزی / مسی', 'ar' => 'برونزي', 'tr' => 'Bronz', 'hex' => '#a97142' ),
		'pearl_white'      => array( 'de' => 'Perlmutt', 'fr' => 'Nacre', 'en' => 'Mother of Pearl', 'it' => 'Madreperla', 'es' => 'Nácar', 'nl' => 'Parelmoer', 'pl' => 'Masa perłowa', 'pt' => 'Madrepérola', 'fa' => 'صدفی', 'ar' => 'صدفي', 'tr' => 'Sedef', 'hex' => '#f4efe6' ),
		'bicolor'          => array( 'de' => 'Bicolor / Mehrfarbig', 'fr' => 'Bicolore', 'en' => 'Two-Tone', 'it' => 'Bicolore', 'es' => 'Bicolor', 'nl' => 'Bicolor', 'pl' => 'Dwukolorowy', 'pt' => 'Bicolor', 'fa' => 'دورنگ (طلایی-نقره‌ای)', 'ar' => 'ثنائي اللون', 'tr' => 'Çift Renk', 'hex' => '#c9b47c' ),
		// Materials
		'stainless_steel'  => array( 'de' => 'Edelstahl', 'fr' => 'Acier inoxydable', 'en' => 'Stainless Steel', 'it' => 'Acciaio inox', 'es' => 'Acero inoxidable', 'nl' => 'Edelstaal (RVS)', 'pl' => 'Stal szlachetna', 'pt' => 'Aço inoxidável', 'fa' => 'استیل ضدزنگ', 'ar' => 'ستانلس ستيل', 'tr' => 'Paslanmaz Çelik' ),
		'sterling_silver'  => array( 'de' => '925 Echt Silber', 'fr' => 'Argent véritable 925', 'en' => '925 Sterling Silver', 'it' => 'Argento 925', 'es' => 'Plata de ley 925', 'nl' => '925 Echt Zilver', 'pl' => 'Srebro próby 925', 'pt' => 'Prata de lei 925', 'fa' => 'نقره استرلینگ ۹۲۵', 'ar' => 'فضة عيار 925', 'tr' => '925 Ayar Gümüş' ),
		'solid_gold'       => array( 'de' => 'Echtgold', 'fr' => 'Or véritable', 'en' => 'Real Gold', 'it' => 'Oro vero', 'es' => 'Oro auténtico', 'nl' => 'Echt goud', 'pl' => 'Prawdziwe złoto', 'pt' => 'Ouro verdadeiro', 'fa' => 'طلای اصل', 'ar' => 'ذهب خالص', 'tr' => 'Gerçek Altın' ),
		'genuine_leather'  => array( 'de' => 'Echtleder', 'fr' => 'Cuir véritable', 'en' => 'Genuine Leather', 'it' => 'Vera pelle', 'es' => 'Cuero genuino', 'nl' => 'Echt leer', 'pl' => 'Skóra naturalna', 'pt' => 'Couro genuíno', 'fa' => 'چرم طبیعی', 'ar' => 'جلد طبيعي', 'tr' => 'Hakiki Deri' ),
		'natural_wood'     => array( 'de' => 'Naturholz', 'fr' => 'Bois naturel', 'en' => 'Natural Wood', 'it' => 'Legno naturale', 'es' => 'Madera natural', 'nl' => 'Natuurhout', 'pl' => 'Drewno naturalne', 'pt' => 'Madeira natural', 'fa' => 'چوب طبیعی', 'ar' => 'خشب طبيعي', 'tr' => 'Doğal Ahşap' ),
		'titanium'         => array( 'de' => 'Titan', 'fr' => 'Titane', 'en' => 'Titanium', 'it' => 'Titanio', 'es' => 'Titanio', 'nl' => 'Titanium', 'pl' => 'Tytan', 'pt' => 'Titânio', 'fa' => 'تیتانیوم', 'ar' => 'تيتانيوم', 'tr' => 'Titanyum' ),
		'ceramic'          => array( 'de' => 'Keramik', 'fr' => 'Céramique', 'en' => 'Ceramic', 'it' => 'Ceramica', 'es' => 'Cerámica', 'nl' => 'Keramiek', 'pl' => 'Ceramika', 'pt' => 'Cerâmica', 'fa' => 'سرامیک', 'ar' => 'سيراميك', 'tr' => 'Seramik' ),
		'silicone'         => array( 'de' => 'Silikon', 'fr' => 'Silicone', 'en' => 'Silicone', 'it' => 'Silicone', 'es' => 'Silicona', 'nl' => 'Siliconen', 'pl' => 'Silikon', 'pt' => 'Silicone', 'fa' => 'سیلیکونی', 'ar' => 'سيليكون', 'tr' => 'Silikon' ),
		'brass'            => array( 'de' => 'Messing', 'fr' => 'Laiton', 'en' => 'Brass', 'it' => 'Ottone', 'es' => 'Latón', 'nl' => 'Messing', 'pl' => 'Mosiądz', 'pt' => 'Latão', 'fa' => 'آلیاژ برنج', 'ar' => 'نحاس', 'tr' => 'Pirinç' ),
		// Metal Purity
		'925_silver'       => array( 'de' => '925er Silber', 'fr' => 'Argent 925', 'en' => '925 Silver', 'it' => 'Argento 925', 'es' => 'Plata 925', 'nl' => '925 Zilver', 'pl' => 'Srebro 925', 'pt' => 'Prata 925', 'fa' => 'نقره ۹۲۵', 'ar' => 'فضة 925', 'tr' => '925 Gümüş' ),
		'333_gold'         => array( 'de' => 'Gold 333 (8 Kt)', 'fr' => 'Or 333 (8 carats)', 'en' => '333 Gold (8K)', 'it' => 'Oro 333 (8 kt)', 'es' => 'Oro 333 (8 qt)', 'nl' => 'Goud 333 (8 kt)', 'pl' => 'Złoto 333 (8K)', 'pt' => 'Ouro 333 (8K)', 'fa' => 'طلای ۳۳۳ (۸ عیار)', 'ar' => 'ذهب 333', 'tr' => '8 Ayar Altın' ),
		'375_gold'         => array( 'de' => 'Gold 375 (9 Kt)', 'fr' => 'Or 375 (9 carats)', 'en' => '375 Gold (9K)', 'it' => 'Oro 375 (9 kt)', 'es' => 'Oro 375 (9 qt)', 'nl' => 'Goud 375 (9 kt)', 'pl' => 'Złoto 375 (9K)', 'pt' => 'Ouro 375 (9K)', 'fa' => 'طلای ۳۷۵ (۹ عیار)', 'ar' => 'ذهب 375', 'tr' => '9 Ayar Altın' ),
		'585_gold'         => array( 'de' => 'Gold 585 (14 Kt)', 'fr' => 'Or 585 (14 carats)', 'en' => '585 Gold (14K)', 'it' => 'Oro 585 (14 kt)', 'es' => 'Oro 585 (14 qt)', 'nl' => 'Goud 585 (14 kt)', 'pl' => 'Złoto 585 (14K)', 'pt' => 'Ouro 585 (14K)', 'fa' => 'طلای ۵۸۵ (۱۴ عیار)', 'ar' => 'ذهب عيار 14', 'tr' => '14 Ayar Altın' ),
		'750_gold'         => array( 'de' => 'Gold 750 (18 Kt)', 'fr' => 'Or 750 (18 carats)', 'en' => '750 Gold (18K)', 'it' => 'Oro 750 (18 kt)', 'es' => 'Oro 750 (18 qt)', 'nl' => 'Goud 750 (18 kt)', 'pl' => 'Złoto 750 (18K)', 'pt' => 'Ouro 750 (18K)', 'fa' => 'طلای ۷۵۰ (۱۸ عیار)', 'ar' => 'ذهب عيار 18', 'tr' => '18 Ayar Altın' ),
		// Stones
		'zirconia'         => array( 'de' => 'Zirkonia', 'fr' => 'Zirconium', 'en' => 'Cubic Zirconia', 'it' => 'Zircone', 'es' => 'Circonita', 'nl' => 'Zirkonia', 'pl' => 'Cyrkonia', 'pt' => 'Zircónia', 'fa' => 'نگین زیرکونیا', 'ar' => 'زركونيا', 'tr' => 'Zirkon Taş' ),
		'crystal'          => array( 'de' => 'Kristall / Strass', 'fr' => 'Cristal / Strass', 'en' => 'Crystal', 'it' => 'Cristallo', 'es' => 'Cristal', 'nl' => 'Kristal', 'pl' => 'Kryształ', 'pt' => 'Cristal', 'fa' => 'کریستال / استراس', 'ar' => 'كريستال', 'tr' => 'Kristal Taş' ),
		'pearl'            => array( 'de' => 'Süßwasserperle', 'fr' => 'Perle d’eau douce', 'en' => 'Freshwater Pearl', 'it' => 'Perla', 'es' => 'Perla', 'nl' => 'Zoetwaterparel', 'pl' => 'Perła', 'pt' => 'Pérola', 'fa' => 'مروارید طبیعی', 'ar' => 'لؤلؤ طبيعي', 'tr' => 'İnci' ),
		'diamond'          => array( 'de' => 'Diamant', 'fr' => 'Diamant', 'en' => 'Diamond', 'it' => 'Diamante', 'es' => 'Diamante', 'nl' => 'Diamant', 'pl' => 'Diament', 'pt' => 'Diamante', 'fa' => 'الماس / برلیان', 'ar' => 'ألماس', 'tr' => 'Pırlanta' ),
		'onyx'             => array( 'de' => 'Onyx', 'fr' => 'Onyx', 'en' => 'Onyx', 'it' => 'Onice', 'es' => 'Ónix', 'nl' => 'Onyx', 'pl' => 'Onyks', 'pt' => 'Ónix', 'fa' => 'سنگ اونیکس', 'ar' => 'أونيكس', 'tr' => 'Oniks' ),
		// Finishes
		'rhodium'          => array( 'de' => 'Rhodiniert', 'fr' => 'Rhodié', 'en' => 'Rhodium Plated', 'it' => 'Rodiato', 'es' => 'Rodiado', 'nl' => 'Gerhodineerd', 'pl' => 'Rodowane', 'pt' => 'Rodiado', 'fa' => 'آبکاری رادیوم', 'ar' => 'مطلي روديوم', 'tr' => 'Rodyum Kaplama' ),
		'gold_plated'      => array( 'de' => 'Vergoldet', 'fr' => 'Plaqué or', 'en' => 'Gold Plated', 'it' => 'Placcato oro', 'es' => 'Bañado en oro', 'nl' => 'Verguld', 'pl' => 'Pozłacane', 'pt' => 'Banhado a ouro', 'fa' => 'آبکاری طلا', 'ar' => 'مطلي ذهب', 'tr' => 'Altın Kaplama' ),
		'rosegold_plated'  => array( 'de' => 'Rosévergoldet', 'fr' => 'Plaqué or rose', 'en' => 'Rose Gold Plated', 'it' => 'Placcato oro rosa', 'es' => 'Bañado en oro rosa', 'nl' => 'Roséverguld', 'pl' => 'Pozłacane różowym złotem', 'pt' => 'Banhado a ouro rosa', 'fa' => 'آبکاری رزگلد', 'ar' => 'مطلي روز غولد', 'tr' => 'Roze Kaplama' ),
		'matte'            => array( 'de' => 'Matt / Gebürstet', 'fr' => 'Mat / Brossé', 'en' => 'Matte / Brushed', 'it' => 'Opaco / Satinato', 'es' => 'Mate / Cepillado', 'nl' => 'Mat / Geborsteld', 'pl' => 'Matowe', 'pt' => 'Mate / Escovado', 'fa' => 'مات / برس‌خورده', 'ar' => 'مطفي', 'tr' => 'Mat' ),
		'polished'         => array( 'de' => 'Hochglanzpoliert', 'fr' => 'Poli brillant', 'en' => 'High Polished', 'it' => 'Lucido', 'es' => 'Pulido brillante', 'nl' => 'Hoogglans gepolijst', 'pl' => 'Polerowane', 'pt' => 'Polido', 'fa' => 'براق آینه‌ای', 'ar' => 'لامع', 'tr' => 'Parlak' ),
		// Gender
		'women'            => array( 'de' => 'Damen', 'fr' => 'Femme', 'en' => 'Women', 'it' => 'Donna', 'es' => 'Mujer', 'nl' => 'Dames', 'pl' => 'Damskie', 'pt' => 'Mulher', 'fa' => 'زنانه', 'ar' => 'نسائي', 'tr' => 'Kadın' ),
		'men'              => array( 'de' => 'Herren', 'fr' => 'Homme', 'en' => 'Men', 'it' => 'Uomo', 'es' => 'Hombre', 'nl' => 'Heren', 'pl' => 'Męskie', 'pt' => 'Homem', 'fa' => 'مردانه', 'ar' => 'رجالي', 'tr' => 'Erkek' ),
		'unisex'           => array( 'de' => 'Unisex / Partner', 'fr' => 'Unisexe / Duo', 'en' => 'Unisex', 'it' => 'Unisex', 'es' => 'Unisex', 'nl' => 'Unisex', 'pl' => 'Unisex', 'pt' => 'Unissexo', 'fa' => 'اسپرت / ست زوج', 'ar' => 'للجنسين', 'tr' => 'Unisex' ),
		'kids'             => array( 'de' => 'Kinder', 'fr' => 'Enfant', 'en' => 'Kids', 'it' => 'Bambini', 'es' => 'Niños', 'nl' => 'Kinderen', 'pl' => 'Dziecięce', 'pt' => 'Criança', 'fa' => 'بچگانه', 'ar' => 'أطفال', 'tr' => 'Çocuk' ),
		// Jewelry & Chain Styles
		'panzerkette'      => array( 'de' => 'Panzerkette', 'fr' => 'Maille gourmette', 'en' => 'Curb Chain', 'it' => 'Maglia grumetta', 'es' => 'Cadena barbada', 'nl' => 'Pantserketting', 'pl' => 'Splot pancerka', 'pt' => 'Malha grumet', 'fa' => 'زنجیر کارتیر / پهن', 'ar' => 'سلسلة كارتير', 'tr' => 'Gurmet Zincir' ),
		'ankerkette'       => array( 'de' => 'Ankerkette', 'fr' => 'Maille forçat / ancre', 'en' => 'Anchor Chain', 'it' => 'Maglia ancora', 'es' => 'Cadena ancla', 'nl' => 'Ankerketting', 'pl' => 'Splot ankier', 'pt' => 'Malha âncora', 'fa' => 'زنجیر لنگر', 'ar' => 'سلسلة مرساة', 'tr' => 'Forse Zincir' ),
		'kordelkette'      => array( 'de' => 'Kordelkette', 'fr' => 'Maille corde', 'en' => 'Rope Chain', 'it' => 'Maglia corda', 'es' => 'Cadena cordón', 'nl' => 'Koordketting', 'pl' => 'Splot kordel', 'pt' => 'Malha corda', 'fa' => 'زنجیر طنابی پیچ', 'ar' => 'سلسلة مجدولة', 'tr' => 'Burgu Zincir' ),
		'veneziakette'     => array( 'de' => 'Veneziakette', 'fr' => 'Maille vénitienne', 'en' => 'Box Chain', 'it' => 'Maglia veneziana', 'es' => 'Cadena veneciana', 'nl' => 'Venetiaanse ketting', 'pl' => 'Splot wenecjana', 'pt' => 'Malha veneziana', 'fa' => 'زنجیر ونیزی', 'ar' => 'سلسلة فينيسيا', 'tr' => 'Venedik Zincir' ),
		'koenigskette'     => array( 'de' => 'Königskette', 'fr' => 'Maille royale', 'en' => 'Byzantine Chain', 'it' => 'Maglia bizantina', 'es' => 'Cadena bizantina', 'nl' => 'Koningsketting', 'pl' => 'Splot królewski', 'pt' => 'Malha imperial', 'fa' => 'زنجیر سلطنتی', 'ar' => 'سلسلة ملكية', 'tr' => 'Kral Zincir' ),
		'schlangenkette'   => array( 'de' => 'Schlangenkette', 'fr' => 'Maille serpent', 'en' => 'Snake Chain', 'it' => 'Maglia snake', 'es' => 'Cadena serpiente', 'nl' => 'Slangenketting', 'pl' => 'Splot żmijka', 'pt' => 'Malha serpente', 'fa' => 'زنجیر ماری', 'ar' => 'سلسلة ثعبان', 'tr' => 'Yılan Zincir' ),
		'creolen'          => array( 'de' => 'Creolen', 'fr' => 'Créoles', 'en' => 'Hoop Earrings', 'it' => 'Orecchini a cerchio', 'es' => 'Pendientes de aro', 'nl' => 'Creolen', 'pl' => 'Kolczyki koła', 'pt' => 'Argolas', 'fa' => 'گوشواره حلقه‌ای', 'ar' => 'أقراط دائرية', 'tr' => 'Halka Küpe' ),
		'ohrstecker'       => array( 'de' => 'Ohrstecker', 'fr' => 'Puces & Clous d’oreilles', 'en' => 'Stud Earrings', 'it' => 'Orecchini a lobo', 'es' => 'Pendientes de botón', 'nl' => 'Oorknopjes', 'pl' => 'Kolczyki sztyfty', 'pt' => 'Brincos de pino', 'fa' => 'گوشواره میخی', 'ar' => 'أقراط صغيرة', 'tr' => 'Vidalı Küpe' ),
		'ohrhaenger'       => array( 'de' => 'Ohrhänger', 'fr' => 'Boucles pendantes', 'en' => 'Drop Earrings', 'it' => 'Orecchini pendenti', 'es' => 'Pendientes colgantes', 'nl' => 'Oorhangers', 'pl' => 'Kolczyki wiszące', 'pt' => 'Brincos pendentes', 'fa' => 'گوشواره آویز', 'ar' => 'أقراط متدلية', 'tr' => 'Sallantılı Küpe' ),
		'chronograph'      => array( 'de' => 'Chronograph', 'fr' => 'Chronographe', 'en' => 'Chronograph', 'it' => 'Cronografo', 'es' => 'Cronógrafo', 'nl' => 'Chronograaf', 'pl' => 'Chronograf', 'pt' => 'Cronógrafo', 'fa' => 'ساعت کرنوگراف', 'ar' => 'كرونوغراف', 'tr' => 'Kronograf' ),
		// Motifs & Symbols
		'heart'            => array( 'de' => 'Herz', 'fr' => 'Cœur', 'en' => 'Heart', 'it' => 'Cuore', 'es' => 'Corazón', 'nl' => 'Hart', 'pl' => 'Serce', 'pt' => 'Coração', 'fa' => 'طرح قلب', 'ar' => 'قلب', 'tr' => 'Kalp' ),
		'rose_flower'      => array( 'de' => 'Rose & Blume', 'fr' => 'Rose & Fleur', 'en' => 'Rose & Flower', 'it' => 'Rosa & Fiore', 'es' => 'Rosa y Flor', 'nl' => 'Roos & Bloem', 'pl' => 'Róża i Kwiat', 'pt' => 'Rosa e Flor', 'fa' => 'طرح گل / رز', 'ar' => 'وردة', 'tr' => 'Gül & Çiçek' ),
		'tree_of_life'     => array( 'de' => 'Lebensbaum', 'fr' => 'Arbre de vie', 'en' => 'Tree of Life', 'it' => 'Albero della vita', 'es' => 'Árbol de la vida', 'nl' => 'Levensboom', 'pl' => 'Drzewo życia', 'pt' => 'Árvore da vida', 'fa' => 'درخت زندگی', 'ar' => 'شجرة الحياة', 'tr' => 'Hayat Ağacı' ),
		'cross'            => array( 'de' => 'Kreuz', 'fr' => 'Croix', 'en' => 'Cross', 'it' => 'Croce', 'es' => 'Cruz', 'nl' => 'Kruis', 'pl' => 'Krzyżyk', 'pt' => 'Cruz', 'fa' => 'طرح صلیب', 'ar' => 'صليب', 'tr' => 'Haç' ),
		'infinity'         => array( 'de' => 'Unendlichkeit', 'fr' => 'Infini', 'en' => 'Infinity', 'it' => 'Infinito', 'es' => 'Infinito', 'nl' => 'Infinity', 'pl' => 'Nieskończoność', 'pt' => 'Infinito', 'fa' => 'طرح بی‌نهایت', 'ar' => 'إنفينيتي', 'tr' => 'Sonsuzluk' ),
		'letter'           => array( 'de' => 'Buchstabe', 'fr' => 'Lettre / Initiale', 'en' => 'Initial Letter', 'it' => 'Lettera / Iniziale', 'es' => 'Letra / Inicial', 'nl' => 'Letter', 'pl' => 'Litera', 'pt' => 'Letra', 'fa' => 'حروف الفبا', 'ar' => 'حرف', 'tr' => 'Harf' ),
		'butterfly'        => array( 'de' => 'Schmetterling', 'fr' => 'Papillon', 'en' => 'Butterfly', 'it' => 'Farfalla', 'es' => 'Mariposa', 'nl' => 'Vlinder', 'pl' => 'Motyl', 'pt' => 'Borboleta', 'fa' => 'طرح پروانه', 'ar' => 'فراشة', 'tr' => 'Kelebek' ),
		// Grocery & Supermarket Canonical Terms
		'organic'          => array( 'de' => 'Bio / Öko', 'fr' => 'Bio / Écologique', 'en' => 'Organic', 'it' => 'Biologico', 'es' => 'Ecológico / Bio', 'nl' => 'Biologisch', 'pl' => 'Ekologiczny', 'pt' => 'Biológico', 'fa' => 'ارگانیک', 'ar' => 'عضوي', 'tr' => 'Organik' ),
		'vegan'            => array( 'de' => 'Vegan', 'fr' => 'Végan', 'en' => 'Vegan', 'it' => 'Vegano', 'es' => 'Vegano', 'nl' => 'Veganistisch', 'pl' => 'Wegański', 'pt' => 'Vegano', 'fa' => 'وگان / گیاهی', 'ar' => 'نباتي', 'tr' => 'Vegan' ),
		'gluten_free'      => array( 'de' => 'Glutenfrei', 'fr' => 'Sans gluten', 'en' => 'Gluten-Free', 'it' => 'Senza glutine', 'es' => 'Sin gluten', 'nl' => 'Glutenvrij', 'pl' => 'Bezglutenowy', 'pt' => 'Sem glúten', 'fa' => 'بدون گلوتن', 'ar' => 'خالي من الغلوتين', 'tr' => 'Glutensiz' ),
		'halal'            => array( 'de' => 'Halal', 'fr' => 'Halal', 'en' => 'Halal', 'it' => 'Halal', 'es' => 'Halal', 'nl' => 'Halal', 'pl' => 'Halal', 'pt' => 'Halal', 'fa' => 'حلال', 'ar' => 'حلال', 'tr' => 'Helal' ),
		'sugar_free'       => array( 'de' => 'Zuckerfrei', 'fr' => 'Sans sucre', 'en' => 'Sugar-Free', 'it' => 'Senza zuccheri', 'es' => 'Sin azúcar', 'nl' => 'Suikervrij', 'pl' => 'Bez cukru', 'pt' => 'Sem açúcar', 'fa' => 'بدون شکر', 'ar' => 'خالي من السكر', 'tr' => 'Şekersiz' ),
		'dairy_free'       => array( 'de' => 'Laktosefrei', 'fr' => 'Sans lactose', 'en' => 'Dairy-Free', 'it' => 'Senza lattosio', 'es' => 'Sin lactosa', 'nl' => 'Lactosevrij', 'pl' => 'Bez laktozy', 'pt' => 'Sem lactose', 'fa' => 'بدون لبنیات / لاکتوز', 'ar' => 'خالي من الألبان', 'tr' => 'Laktozsuz' ),
		'keto'             => array( 'de' => 'Keto', 'fr' => 'Cétogène (Keto)', 'en' => 'Keto-Friendly', 'it' => 'Chetogenico', 'es' => 'Keto', 'nl' => 'Keto', 'pl' => 'Keto', 'pt' => 'Cetogénico', 'fa' => 'کتوژنیک', 'ar' => 'كيتو', 'tr' => 'Keto' ),
		'fresh_farm'       => array( 'de' => 'Tagesfrisch', 'fr' => 'Frais du jour', 'en' => 'Farm Fresh', 'it' => 'Fresco di giornata', 'es' => 'Fresco del día', 'nl' => 'Dagvers', 'pl' => 'Świeże', 'pt' => 'Fresco do dia', 'fa' => 'تازه‌چین روز', 'ar' => 'طازج يومياً', 'tr' => 'Günlük Taze' ),
		// Restaurant / Cafe / Bistro Canonical Terms
		'spicy_mild'       => array( 'de' => 'Mild', 'fr' => 'Doux', 'en' => 'Mild', 'it' => 'Delicato', 'es' => 'Suave', 'nl' => 'Mild', 'pl' => 'Łagodne', 'pt' => 'Suave', 'fa' => 'ملایم', 'ar' => 'معتدل', 'tr' => 'Az Acılı' ),
		'spicy_medium'     => array( 'de' => 'Mittelscharf', 'fr' => 'Moyennement épicé', 'en' => 'Medium Spice', 'it' => 'Medio piccante', 'es' => 'Picante medio', 'nl' => 'Gemiddeld pittig', 'pl' => 'Średnio ostre', 'pt' => 'Picante médio', 'fa' => 'متوسط تند', 'ar' => 'حار وسط', 'tr' => 'Orta Acılı' ),
		'spicy_hot'        => array( 'de' => 'Scharf', 'fr' => 'Épicé / Fort', 'en' => 'Hot & Spicy', 'it' => 'Piccante', 'es' => 'Muy picante', 'nl' => 'Heet / Pittig', 'pl' => 'Bardzo ostre', 'pt' => 'Picante forte', 'fa' => 'بسیار تند', 'ar' => 'حار جداً', 'tr' => 'Çok Acılı' ),
		'vegetarian'       => array( 'de' => 'Vegetarisch', 'fr' => 'Végétarien', 'en' => 'Vegetarian', 'it' => 'Vegetariano', 'es' => 'Vegetariano', 'nl' => 'Vegetarisch', 'pl' => 'Wegetariańskie', 'pt' => 'Vegetariano', 'fa' => 'گیاهی (وجترین)', 'ar' => 'نباتي', 'tr' => 'Vejetaryen' ),
		'chef_special'     => array( 'de' => 'Empfehlung des Hauses', 'fr' => 'Suggestion du Chef', 'en' => "Chef's Special", 'it' => 'Speciale dello Chef', 'es' => 'Especial del Chef', 'nl' => 'Tip van de Chef', 'pl' => 'Poleca Szef Kuchni', 'pt' => 'Especialidade do Chef', 'fa' => 'پیشنهاد سرآشپز', 'ar' => 'اختيار الشيف', 'tr' => 'Şefin Özel Seçimi' ),
		'main_course'      => array( 'de' => 'Hauptgericht', 'fr' => 'Plat principal', 'en' => 'Main Course', 'it' => 'Piatto principale', 'es' => 'Plato principal', 'nl' => 'Hoofdgerecht', 'pl' => 'Danie główne', 'pt' => 'Prato principal', 'fa' => 'غذای اصلی', 'ar' => 'طبق رئيسي', 'tr' => 'Ana Yemek' ),
		'beverage'         => array( 'de' => 'Getränk & Café', 'fr' => 'Boisson & Café', 'en' => 'Drinks & Coffee', 'it' => 'Bevanda & Caffè', 'es' => 'Bebida y Café', 'nl' => 'Drank & Koffie', 'pl' => 'Napoje i Kawa', 'pt' => 'Bebida e Café', 'fa' => 'نوشیدنی و قهوه', 'ar' => 'مشروبات وقهوة', 'tr' => 'İçecek & Kahve' ),
		'dessert'          => array( 'de' => 'Dessert', 'fr' => 'Dessert', 'en' => 'Dessert', 'it' => 'Dolce', 'es' => 'Postre', 'nl' => 'Nagerecht', 'pl' => 'Deser', 'pt' => 'Sobremesa', 'fa' => 'دسر و شیرینی', 'ar' => 'حلويات', 'tr' => 'Tatlı' ),
		// Perfume & Fragrance Canonical Terms
		'woody'            => array( 'de' => 'Holzig', 'fr' => 'Boisé', 'en' => 'Woody', 'it' => 'Legnoso', 'es' => 'Amaderado', 'nl' => 'Houtachtig', 'pl' => 'Drzewny', 'pt' => 'Amadeirado', 'fa' => 'چوبی', 'ar' => 'خشبي', 'tr' => 'Odunsu' ),
		'floral'           => array( 'de' => 'Blumig', 'fr' => 'Floral', 'en' => 'Floral', 'it' => 'Floreale', 'es' => 'Floral', 'nl' => 'Bloemig', 'pl' => 'Kwiatowy', 'pt' => 'Floral', 'fa' => 'گلی / ملایم', 'ar' => 'زهري', 'tr' => 'Çiçeksi' ),
		'oriental'         => array( 'de' => 'Orientalisch / Warm', 'fr' => 'Oriental / Ambré', 'en' => 'Oriental & Amber', 'it' => 'Orientale', 'es' => 'Oriental', 'nl' => 'Oriëntaals', 'pl' => 'Orientalny', 'pt' => 'Oriental', 'fa' => 'شرقی و گرم', 'ar' => 'شرقي وعنبري', 'tr' => 'Oryantal' ),
		'citrus'           => array( 'de' => 'Zitrisch / Frisch', 'fr' => 'Hespéridé / Frais', 'en' => 'Citrus & Fresh', 'it' => 'Agrumato', 'es' => 'Cítrico', 'nl' => 'Citrus', 'pl' => 'Cytrusowy', 'pt' => 'Cítrico', 'fa' => 'مرکباتی و خنک', 'ar' => 'حمضي ومنعش', 'tr' => 'Narenciye & Ferah' ),
		'aquatic'          => array( 'de' => 'Aquatisch / Marin', 'fr' => 'Aquatique / Marin', 'en' => 'Aquatic & Marine', 'it' => 'Acquatico', 'es' => 'Acuático', 'nl' => 'Aquatisch', 'pl' => 'Wodny', 'pt' => 'Aquático', 'fa' => 'خنک و اقیانوسی', 'ar' => 'مائي', 'tr' => 'Sucul & Deniz' ),
		'gourmand'         => array( 'de' => 'Süß / Gourmand', 'fr' => 'Gourmand', 'en' => 'Gourmand & Sweet', 'it' => 'Gourmand', 'es' => 'Gourmand', 'nl' => 'Gourmand', 'pl' => 'Gourmand', 'pt' => 'Gourmand', 'fa' => 'شیرین و وانیلی', 'ar' => 'حلو وغورماند', 'tr' => 'Gurme & Tatlı' ),
		'edp'              => array( 'de' => 'Eau de Parfum', 'fr' => 'Eau de Parfum', 'en' => 'Eau de Parfum', 'it' => 'Eau de Parfum', 'es' => 'Eau de Parfum', 'nl' => 'Eau de Parfum', 'pl' => 'Woda perfumowana (EDP)', 'pt' => 'Eau de Parfum', 'fa' => 'ادوپرفیوم (EDP)', 'ar' => 'أو دو برفيوم', 'tr' => 'Eau de Parfum' ),
		'edt'              => array( 'de' => 'Eau de Toilette', 'fr' => 'Eau de Toilette', 'en' => 'Eau de Toilette', 'it' => 'Eau de Toilette', 'es' => 'Eau de Toilette', 'nl' => 'Eau de Toilette', 'pl' => 'Woda toaletowa (EDT)', 'pt' => 'Eau de Toilette', 'fa' => 'ادوتویلت (EDT)', 'ar' => 'أو دو تواليت', 'tr' => 'Eau de Toilette' ),
		'extrait'          => array( 'de' => 'Extrait de Parfum', 'fr' => 'Extrait de Parfum', 'en' => 'Extrait de Parfum', 'it' => 'Extrait de Parfum', 'es' => 'Extrait de Parfum', 'nl' => 'Extrait de Parfum', 'pl' => 'Ekstrakt perfum', 'pt' => 'Extrait de Parfum', 'fa' => 'اکستریت د پارفوم', 'ar' => 'إكستريت دو برفيوم', 'tr' => 'Extrait de Parfum' ),
		'edc'              => array( 'de' => 'Eau de Cologne', 'fr' => 'Eau de Cologne', 'en' => 'Eau de Cologne', 'it' => 'Eau de Cologne', 'es' => 'Eau de Cologne', 'nl' => 'Eau de Cologne', 'pl' => 'Woda kolońska', 'pt' => 'Eau de Cologne', 'fa' => 'ادکلن (EDC)', 'ar' => 'أو دو كولون', 'tr' => 'Eau de Cologne' ),
		'oud'              => array( 'de' => 'Oud / Adlerholz', 'fr' => 'Oud', 'en' => 'Oud', 'it' => 'Oud', 'es' => 'Oud', 'nl' => 'Oud', 'pl' => 'Oud', 'pt' => 'Oud', 'fa' => 'عود', 'ar' => 'عود', 'tr' => 'Ud' ),
		'vanilla'          => array( 'de' => 'Vanille', 'fr' => 'Vanille', 'en' => 'Vanilla', 'it' => 'Vaniglia', 'es' => 'Vainilla', 'nl' => 'Vanille', 'pl' => 'Wanilia', 'pt' => 'Baunilha', 'fa' => 'وانیل', 'ar' => 'فانيليا', 'tr' => 'Vanilya' ),
		'bergamot'         => array( 'de' => 'Bergamotte', 'fr' => 'Bergamote', 'en' => 'Bergamot', 'it' => 'Bergamotto', 'es' => 'Bergamota', 'nl' => 'Bergamot', 'pl' => 'Bergamotka', 'pt' => 'Bergamota', 'fa' => 'ترنج (برگاموت)', 'ar' => 'برغموت', 'tr' => 'Bergamot' ),
		'amber'            => array( 'de' => 'Amber', 'fr' => 'Ambre', 'en' => 'Amber', 'it' => 'Ambra', 'es' => 'Ámbar', 'nl' => 'Amber', 'pl' => 'Ambra', 'pt' => 'Âmbar', 'fa' => 'کهربا / عنبر', 'ar' => 'عنبر', 'tr' => 'Amber' ),
		'musk'             => array( 'de' => 'Moschus', 'fr' => 'Musc', 'en' => 'Musk', 'it' => 'Muschio', 'es' => 'Almizcle', 'nl' => 'Muskus', 'pl' => 'Piżmo', 'pt' => 'Almíscar', 'fa' => 'مشک', 'ar' => 'مسك', 'tr' => 'Misk' ),
		'sandalwood'       => array( 'de' => 'Sandelholz', 'fr' => 'Bois de santal', 'en' => 'Sandalwood', 'it' => 'Sandalo', 'es' => 'Sándalo', 'nl' => 'Sandelhout', 'pl' => 'Drzewo sandałowe', 'pt' => 'Sândalo', 'fa' => 'چوب صندل', 'ar' => 'خشب الصندل', 'tr' => 'Sandal Ağacı' ),
		'jasmine'          => array( 'de' => 'Jasmin', 'fr' => 'Jasmin', 'en' => 'Jasmine', 'it' => 'Gelsomino', 'es' => 'Jazmín', 'nl' => 'Jasmijn', 'pl' => 'Jaśmin', 'pt' => 'Jasmim', 'fa' => 'گل یاس', 'ar' => 'ياسمين', 'tr' => 'Yasemin' ),
		// Lighters, Vape & Pods Canonical Terms
		'nic_salt'         => array( 'de' => 'Nikotinsalz (Nic Salt)', 'fr' => 'Sels de nicotine', 'en' => 'Nicotine Salt', 'it' => 'Sali di nicotina', 'es' => 'Sales de nicotina', 'nl' => 'Nicotine Salt', 'pl' => 'Sól nikotynowa', 'pt' => 'Nic Salt', 'fa' => 'سالت نیکوتین', 'ar' => 'سالت نيكوتين', 'tr' => 'Salt Likit' ),
		'jet_torch'        => array( 'de' => 'Jet-Flamme (Turbo)', 'fr' => 'Flamme chalumeau (Jet)', 'en' => 'Jet Torch Flame', 'it' => 'Fiamma Jet / Torcia', 'es' => 'Llama Jet / Soplete', 'nl' => 'Jet-vlam (Turbo)', 'pl' => 'Płomień żarowy (Jet)', 'pt' => 'Chama Jet', 'fa' => 'فندک اتمی / توربو', 'ar' => 'شعلة نفاثة (توربو)', 'tr' => 'Pürmüz / Jet Alev' ),
		'plasma_arc'       => array( 'de' => 'Plasma-Lichtbogen', 'fr' => 'Arc plasma USB', 'en' => 'Electric Plasma Arc', 'it' => 'Arco elettrico plasma', 'es' => 'Arco eléctrico plasma', 'nl' => 'Elektrische plasmaboog', 'pl' => 'Łuk plazmowy USB', 'pt' => 'Arco de plasma', 'fa' => 'فندک پلاسما / شارژی', 'ar' => 'بلازما كهربائية', 'tr' => 'Plazma Ark' ),
		'windproof_flint'  => array( 'de' => 'Sturmfeuerzeug (Reibrad)', 'fr' => 'Tempête / Pierre à briquet', 'en' => 'Windproof / Flint', 'it' => 'Antivento / Pietrina', 'es' => 'Cortaviento / Piedra', 'nl' => 'Stormaansteker', 'pl' => 'Wiatroszczelna / Krzesiwo', 'pt' => 'À prova de vento', 'fa' => 'ضد باد / چخماقی', 'ar' => 'مقاومة للرياح / حجر', 'tr' => 'Rüzgara Dayanıklı / Çakmak Taşlı' ),
		'butane_gas'       => array( 'de' => 'Nachfüllbares Butangas', 'fr' => 'Gaz butane rechargeable', 'en' => 'Refillable Butane', 'it' => 'Gas butano ricaricabile', 'es' => 'Gas butano recargable', 'nl' => 'Navulbaar butaangas', 'pl' => 'Gaz butan', 'pt' => 'Gás butano', 'fa' => 'گازی (قابل شارژ مجدد)', 'ar' => 'غاز بوتان قابل لإعادة التعبئة', 'tr' => 'Doldurulabilir Gazlı' ),
	);

	/**
	 * Get singleton instance.
	 *
	 * @return AuraShop_I18n
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Normalize any locale/tag ('fr_FR', 'fr-BE', 'de_DE_formal') to 2-letter ISO code ('fr', 'de').
	 *
	 * @param string $raw Raw language string.
	 * @return string
	 */
	private function normalize_lang_code( $raw ) {
		$raw = strtolower( trim( (string) $raw ) );
		if ( '' === $raw || 'all' === $raw ) {
			return '';
		}
		if ( preg_match( '/^([a-z]{2})(?:[-_]|$)/', $raw, $m ) ) {
			return 'nb' === $m[1] ? 'no' : $m[1];
		}
		return '';
	}

	/**
	 * Detect active 2-letter language code across ALL multilingual plugins, URL prefixes & WordPress locale!
	 *
	 * @return string
	 */
	public function get_current_language() {
		// 1. Explicit language forced during AJAX / REST execution
		if ( '' !== $this->forced_lang ) {
			return $this->forced_lang;
		}

		// 1b. Admin Hub Dashboard language switcher override (strictly inside WSP Hub pages only)
		if ( class_exists( '\WSP_Elementor_Product\Admin_Hub' ) && \WSP_Elementor_Product\Admin_Hub::is_hub_page_request() ) {
			$hub_lang = \WSP_Elementor_Product\Admin_Hub::get_effective_hub_lang();
			if ( '' !== $hub_lang ) {
				return $hub_lang;
			}
		}

		// Never leak frontend Polylang cookies/filters into regular non-WSP WordPress admin screens.
		if ( is_admin() && ! wp_doing_ajax() ) {
			$wp_loc = function_exists( 'determine_locale' ) ? (string) determine_locale() : '';
			if ( '' === $wp_loc ) {
				$wp_loc = function_exists( 'get_user_locale' ) ? (string) get_user_locale() : (string) get_locale();
			}
			$code = $this->normalize_lang_code( $wp_loc );
			return '' !== $code ? $code : 'en';
		}

		// 2. Explicit AJAX/REST request parameter if called before switch_language_context()
		if ( ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) && ! empty( $_REQUEST['lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$req_lang = $this->normalize_lang_code( sanitize_text_field( wp_unslash( $_REQUEST['lang'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( '' !== $req_lang ) {
				return $req_lang;
			}
		}

		// 3. WPML
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$wpml_lang = apply_filters( 'wpml_current_language', null );
			$code      = $this->normalize_lang_code( (string) $wpml_lang );
			if ( '' !== $code ) {
				return $code;
			}
		}
		if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
			$code = $this->normalize_lang_code( (string) ICL_LANGUAGE_CODE );
			if ( '' !== $code ) {
				return $code;
			}
		}

		// 4. Polylang (function + PLL() object fallback for early/custom hooks)
		if ( function_exists( 'pll_current_language' ) ) {
			$pll_lang = pll_current_language( 'slug' );
			$code     = $this->normalize_lang_code( (string) $pll_lang );
			if ( '' !== $code ) {
				return $code;
			}
		}
		if ( function_exists( 'PLL' ) && isset( PLL()->curlang ) && is_object( PLL()->curlang ) && ! empty( PLL()->curlang->slug ) ) {
			$code = $this->normalize_lang_code( (string) PLL()->curlang->slug );
			if ( '' !== $code ) {
				return $code;
			}
		}

		// 5. TranslatePress
		if ( ! empty( $GLOBALS['TRP_LANGUAGE'] ) ) {
			$code = $this->normalize_lang_code( (string) $GLOBALS['TRP_LANGUAGE'] );
			if ( '' !== $code ) {
				return $code;
			}
		}

		// 6. Weglot / qTranslate-XT / GTranslate / Falang
		if ( function_exists( 'weglot_get_current_language' ) ) {
			$code = $this->normalize_lang_code( (string) weglot_get_current_language() );
			if ( '' !== $code ) {
				return $code;
			}
		}
		if ( function_exists( 'qtranxf_getLanguage' ) ) {
			$code = $this->normalize_lang_code( (string) qtranxf_getLanguage() );
			if ( '' !== $code ) {
				return $code;
			}
		}
		if ( ! empty( $_SERVER['HTTP_X_GT_LANG'] ) ) {
			$code = $this->normalize_lang_code( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_GT_LANG'] ) ) );
			if ( '' !== $code ) {
				return $code;
			}
		}

		// 7. URL Path Prefix Detection (e.g. https://example.com/fr/product-category/... or HTTP_REFERER in AJAX!)
		$uri_to_check = '';
		if ( ! empty( $_SERVER['REQUEST_URI'] ) ) {
			$uri_to_check = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		}
		if ( ( false !== strpos( $uri_to_check, 'admin-ajax.php' ) || false !== strpos( $uri_to_check, 'wp-json' ) ) && ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$ref_path = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), PHP_URL_PATH );
			if ( is_string( $ref_path ) ) {
				$uri_to_check = $ref_path;
			}
		}
		if ( '' !== $uri_to_check ) {
			$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
			$rel_path  = $uri_to_check;
			if ( '' !== $home_path && '/' !== $home_path && 0 === strpos( $rel_path, rtrim( $home_path, '/' ) ) ) {
				$rel_path = substr( $rel_path, strlen( rtrim( $home_path, '/' ) ) );
			}
			if ( preg_match( '#^/([a-z]{2})(?:[-_][a-zA-Z]{2})?(?:/|$|\?)#', $rel_path, $um ) ) {
				$url_lang = strtolower( $um[1] );
				if ( in_array( $url_lang, self::$known_url_langs, true ) ) {
					return 'nb' === $url_lang ? 'no' : $url_lang;
				}
			}
		}

		// 8. WordPress HTML language attribute / determine_locale / get_locale
		if ( function_exists( 'get_bloginfo' ) ) {
			$blog_lang = $this->normalize_lang_code( (string) get_bloginfo( 'language' ) );
			if ( '' !== $blog_lang ) {
				return $blog_lang;
			}
		}

		$locale = $this->get_current_locale();
		$code   = $this->normalize_lang_code( $locale );
		return '' !== $code ? $code : 'en';
	}

	/**
	 * Get full WordPress locale.
	 *
	 * @return string
	 */
	public function get_current_locale() {
		if ( function_exists( 'determine_locale' ) ) {
			return (string) determine_locale();
		}
		return (string) get_locale();
	}

	/**
	 * Switch active language context during AJAX / REST calls across WPML, Polylang, TranslatePress & WP Core!
	 *
	 * @param string $lang Language code or locale.
	 */
	public function switch_language_context( $lang ) {
		if ( empty( $lang ) ) {
			return;
		}
		// Never switch global WordPress / Polylang locale during regular non-AJAX/non-REST wp-admin page loads.
		if ( is_admin() && ! ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$norm = $this->normalize_lang_code( $lang );
		if ( '' !== $norm ) {
			$this->forced_lang = $norm;
		}
		$clean_lang = '' !== $norm ? $norm : sanitize_key( $lang );

		// 1. WPML
		if ( isset( $GLOBALS['sitepress'] ) && is_object( $GLOBALS['sitepress'] ) && method_exists( $GLOBALS['sitepress'], 'switch_lang' ) ) {
			$GLOBALS['sitepress']->switch_lang( $clean_lang );
		}

		// 2. Polylang
		if ( function_exists( 'PLL' ) && isset( PLL()->model ) && is_object( PLL()->model ) && method_exists( PLL()->model, 'get_language' ) ) {
			$lang_obj = PLL()->model->get_language( $clean_lang );
			if ( $lang_obj ) {
				PLL()->curlang = $lang_obj;
			}
		}

		// 3. TranslatePress
		$locale_map = array(
			'de' => 'de_DE',
			'fr' => 'fr_FR',
			'en' => 'en_US',
			'it' => 'it_IT',
			'es' => 'es_ES',
			'nl' => 'nl_NL',
			'pl' => 'pl_PL',
			'pt' => 'pt_PT',
			'fa' => 'fa_IR',
			'ar' => 'ar',
			'tr' => 'tr_TR',
			'ru' => 'ru_RU',
			'sv' => 'sv_SE',
			'da' => 'da_DK',
			'no' => 'nb_NO',
			'fi' => 'fi',
			'cs' => 'cs_CZ',
			'sk' => 'sk_SK',
			'hu' => 'hu_HU',
			'ro' => 'ro_RO',
			'bg' => 'bg_BG',
			'el' => 'el',
			'uk' => 'uk',
		);

		$target_locale = strpos( (string) $lang, '_' ) !== false
			? sanitize_text_field( (string) $lang )
			: ( isset( $locale_map[ $clean_lang ] ) ? $locale_map[ $clean_lang ] : '' );

		if ( isset( $GLOBALS['TRP_LANGUAGE'] ) && '' !== $target_locale ) {
			$GLOBALS['TRP_LANGUAGE'] = $target_locale;
		}

		// 4. WordPress Core Locale Switch (also updates WooCommerce currency/number/core translations!)
		if ( '' !== $target_locale && function_exists( 'switch_to_locale' ) ) {
			if ( $this->normalize_lang_code( $this->get_current_locale() ) !== $clean_lang ) {
				switch_to_locale( $target_locale );
			}
		}
	}

	/**
	 * Determine whether active language is RTL.
	 *
	 * @return bool
	 */
	public function is_rtl() {
		$lang = $this->get_current_language();
		if ( in_array( $lang, array( 'fa', 'ar', 'he', 'ur', 'ku', 'ps' ), true ) ) {
			return true;
		}
		if ( '' === $this->forced_lang && function_exists( 'is_rtl' ) && is_rtl() ) {
			return true;
		}
		return false;
	}

	/**
	 * Determine whether active language is Persian.
	 *
	 * @return bool
	 */
	public function is_persian() {
		return 'fa' === $this->get_current_language();
	}

	/**
	 * Smart string translation with 3-tier resolution:
	 * 1. Custom `.mo` override in `aurashop-smart-suite` textdomain (Loco Translate / WPML String Translation).
	 * 2. Built-in native dictionary (`de`, `fr`, `en`, `it`, `es`, `nl`, `pl`, `pt`, `fa`, `ar`, `tr`).
	 * 3. Installed WooCommerce official `.mo` translation for 100+ additional languages!
	 *
	 * @param string $key Dictionary key.
	 * @return string
	 */
	public static function t( $key ) {
		$self       = self::instance();
		$lang       = $self->get_current_language();
		$en_default = isset( self::$dictionary['en'][ $key ] ) ? self::$dictionary['en'][ $key ] : $key;

		// 1. Allow site owners using Loco Translate / WPML String Translation to override strings
		if ( 'en' !== $lang ) {
			$translated = translate( $en_default, 'aurashop-smart-suite' );
			if ( $translated !== $en_default ) {
				return $translated;
			}
		}

		// 2. Built-in luxury boutique dictionary for active language
		if ( isset( self::$dictionary[ $lang ][ $key ] ) ) {
			return self::$dictionary[ $lang ][ $key ];
		}

		// 3. WooCommerce Core `.mo` fallback for any other WordPress language (SV, DA, CS, RO, HU, EL, RU, JA, etc.)
		if ( 'en' !== $lang && isset( self::$wc_core_fallbacks[ $key ] ) ) {
			$wc_src   = self::$wc_core_fallbacks[ $key ];
			$wc_trans = translate( $wc_src, 'woocommerce' );
			if ( $wc_trans !== $wc_src ) {
				return 'badge_sale' === $key ? rtrim( $wc_trans, '!¡ ' ) : $wc_trans;
			}
		}

		return $en_default;
	}

	/**
	 * Get translated label for a Canonical Smart Facet key (e.g. 'color' -> 'Farbe' / 'Couleur' / 'رنگ').
	 *
	 * @param string $facet_key Canonical key.
	 * @param string $fallback  Fallback label.
	 * @return string
	 */
	public function get_smart_facet_label( $facet_key, $fallback = '' ) {
		$lang = $this->get_current_language();
		if ( isset( self::$canonical_facet_labels[ $facet_key ] ) ) {
			$map = self::$canonical_facet_labels[ $facet_key ];
			if ( isset( $map[ $lang ] ) ) {
				return $map[ $lang ];
			}
			return isset( $map['en'] ) ? $map['en'] : $fallback;
		}

		$clean = preg_replace( '/^(?:l_|pa_|attr_|wc_)+/iu', '', (string) $fallback );
		$clean = str_replace( array( '_', '-' ), ' ', $clean );
		$clean = trim( $clean );
		return '' !== $clean ? mb_convert_case( $clean, MB_CASE_TITLE, 'UTF-8' ) : $facet_key;
	}

	/**
	 * Get translated label for a Canonical Smart Term slug (e.g. 'stainless_steel' -> 'Acier inoxydable' / 'Edelstahl').
	 *
	 * @param string $term_slug Canonical term slug.
	 * @param string $fallback  Fallback original label.
	 * @return string
	 */
	public function get_smart_term_label( $term_slug, $fallback = '' ) {
		$lang = $this->get_current_language();
		if ( isset( self::$canonical_term_labels[ $term_slug ] ) ) {
			$map = self::$canonical_term_labels[ $term_slug ];
			if ( isset( $map[ $lang ] ) ) {
				return $map[ $lang ];
			}
			if ( isset( $map['en'] ) ) {
				return $map['en'];
			}
		}

		// Ring size dynamic formatting ('gr-52' -> 'Gr. 52' in DE, 'Taille 52' in FR, 'سایز ۵۲' in FA)
		if ( preg_match( '/^gr-(\d{2})$/', $term_slug, $m ) ) {
			return self::t( 'ring_size_prefix' ) . $this->format_digits( $m[1] );
		}

		// Variant number fallback ('var-1' -> 'Modell 1' in DE, 'Modèle 1' in FR, 'طرح ۱' in FA)
		if ( preg_match( '/^var-(\d+)$/', $term_slug, $m ) ) {
			return self::t( 'variant_prefix' ) . $this->format_digits( $m[1] );
		}

		return '' !== $fallback ? $fallback : $term_slug;
	}

	/**
	 * Get canonical hex color for a canonical color slug.
	 *
	 * @param string $term_slug Canonical slug.
	 * @return string
	 */
	public function get_canonical_color_hex( $term_slug ) {
		if ( isset( self::$canonical_term_labels[ $term_slug ]['hex'] ) ) {
			return self::$canonical_term_labels[ $term_slug ]['hex'];
		}
		return '';
	}

	/**
	 * Export localized frontend strings for JavaScript.
	 *
	 * @return array<string, string>
	 */
	public function get_js_strings() {
		$keys = array(
			'filters',
			'all_filters',
			'clear_all',
			'reset_filters',
			'apply_filters',
			'show_results',
			'loading',
			'add_to_cart',
			'added_to_cart',
			'select_options',
			'quick_view',
			'close',
			'no_products_title',
			'no_products_desc',
			'load_more',
			'all_products',
			'filtering_results',
			'filter_error_retry',
			'retry',
			'clear_search',
		);
		$out  = array();
		foreach ( $keys as $key ) {
			$out[ $key ] = self::t( $key );
		}
		$out['addedToCart'] = self::t( 'added_to_cart' );
		return $out;
	}

	/**
	 * Translate taxonomy/term ID to active language.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return int
	 */
	public function translate_term_id( $term_id, $taxonomy ) {
		$term_id = (int) $term_id;
		if ( $term_id <= 0 ) {
			return 0;
		}
		$lang = $this->get_current_language();
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$translated = apply_filters( 'wpml_object_id', $term_id, $taxonomy, true, $lang );
			if ( $translated ) {
				return (int) $translated;
			}
		}
		if ( function_exists( 'pll_get_term' ) ) {
			$translated = pll_get_term( $term_id, $lang );
			if ( $translated ) {
				return (int) $translated;
			}
		}
		return $term_id;
	}

	/**
	 * Get translated human-readable label for a taxonomy in the active language!
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return string
	 */
	public function get_taxonomy_label( $taxonomy ) {
		if ( 'product_cat' === $taxonomy ) {
			return self::t( 'categories' );
		}
		if ( 'product_tag' === $taxonomy ) {
			return self::t( 'tags' );
		}
		if ( in_array( $taxonomy, array( 'product_brand', 'pwb-brand', 'yith_product_brand' ), true ) ) {
			return self::t( 'brands' );
		}

		$label = function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $taxonomy ) : $taxonomy;

		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$label = apply_filters( 'wpml_translate_single_string', $label, 'WordPress', 'taxonomy singular name: ' . $label, $this->get_current_language() );
		}
		if ( function_exists( 'pll__' ) ) {
			$label = pll__( $label );
		}

		// Automatically translate known canonical attributes (e.g. FARBEN / Ringgröße -> Couleur / Taille de bague in FR!)
		if ( class_exists( 'AuraShop_Smart_Extractor' ) ) {
			$canonical = AuraShop_Smart_Extractor::instance()->normalize_facet_key( $taxonomy, $label );
			if ( '' !== $canonical && isset( self::$canonical_facet_labels[ $canonical ] ) ) {
				return $this->get_smart_facet_label( $canonical, $label );
			}
		}

		$label = preg_replace( '/^(?:l_|pa_|attr_)+/iu', '', (string) $label );
		return $label;
	}

	/**
	 * Format numerals smartly.
	 *
	 * @param string|int|float $value           Input value.
	 * @param bool|null        $convert_persian Force conversion or auto-detect.
	 * @return string
	 */
	public function format_digits( $value, $convert_persian = null ) {
		$str = (string) $value;
		if ( null === $convert_persian ) {
			$convert_persian = $this->is_persian();
		}
		if ( ! $convert_persian ) {
			return $str;
		}
		$en = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
		$fa = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
		return str_replace( $en, $fa, $str );
	}

	/**
	 * Alias for format_digits used across card & filter renderers.
	 *
	 * @param string|int|float $value           Input value.
	 * @param bool|null        $convert_persian Force conversion or auto-detect.
	 * @return string
	 */
	public function format_number( $value, $convert_persian = null ) {
		return $this->format_digits( $value, $convert_persian );
	}

	/**
	 * Resolve a term object or raw text to a canonical color hex.
	 *
	 * @param WP_Term|null $term               Term object.
	 * @param bool         $is_color_attribute Whether parent attribute is color.
	 * @return string Hex color or empty string.
	 */
	public function resolve_term_color( $term, $is_color_attribute = false ) {
		if ( ! $term || empty( $term->term_id ) ) {
			return '';
		}

		if ( preg_match( '/^\d+$/', trim( $term->name ) ) ) {
			$explicit = get_term_meta( $term->term_id, 'color', true );
			if ( empty( $explicit ) ) {
				$explicit = get_term_meta( $term->term_id, 'product_attribute_color', true );
			}
			if ( is_string( $explicit ) && preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', trim( $explicit ) ) ) {
				return trim( $explicit );
			}
			return '';
		}

		$meta_keys = array(
			'color',
			'product_attribute_color',
			'pa_color',
			'swatch_color',
			'vi_wpvs_terms_params',
			'cfvsw_color',
		);

		foreach ( $meta_keys as $meta_key ) {
			$val = get_term_meta( $term->term_id, $meta_key, true );
			if ( is_array( $val ) && ! empty( $val['color'] ) ) {
				$val = is_array( $val['color'] ) ? reset( $val['color'] ) : $val['color'];
			}
			if ( is_string( $val ) ) {
				$val = trim( $val );
				if ( preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', $val ) || strpos( $val, 'rgb' ) === 0 ) {
					return $val;
				}
			}
		}

		return $this->match_text_to_color_hex( $term->name . ' ' . urldecode( $term->slug ) );
	}

	/**
	 * Match any color word across DE/FR/EN/IT/ES/NL/PL/PT/FA/AR/TR to Hex.
	 *
	 * @param string $text Input text.
	 * @return string Hex or empty string.
	 */
	public function match_text_to_color_hex( $text ) {
		$lower = mb_strtolower( trim( (string) $text ), 'UTF-8' );
		if ( '' === $lower || preg_match( '/^\d+$/', $lower ) ) {
			return '';
		}

		$map = array(
			'roségold'       => '#d89b88',
			'rosegold'       => '#d89b88',
			'rose gold'      => '#d89b88',
			'rosévergoldet'  => '#d89b88',
			'rosevergoldet'  => '#d89b88',
			'or rose'        => '#d89b88',
			'plaqué or rose' => '#d89b88',
			'oro rosa'       => '#d89b88',
			'ouro rosa'      => '#d89b88',
			'رزگلد'          => '#d89b88',
			'رز گلد'         => '#d89b88',
			'goldfarben'     => '#d4af37',
			'goldfarbig'     => '#d4af37',
			'gelbgold'       => '#d4af37',
			'vergoldet'      => '#d4af37',
			'or jaune'       => '#d4af37',
			'plaqué or'      => '#d4af37',
			'doré'           => '#d4af37',
			'dorée'          => '#d4af37',
			'dorado'         => '#d4af37',
			'dourado'        => '#d4af37',
			'goudkleurig'    => '#d4af37',
			'goud'           => '#d4af37',
			'gold'           => '#d4af37',
			'طلایی'          => '#d4af37',
			'ذهبي'           => '#d4af37',
			'altın'          => '#d4af37',
			'silberfarben'   => '#c8ccd0',
			'silberfarbig'   => '#c8ccd0',
			'weißgold'       => '#c8ccd0',
			'weissgold'      => '#c8ccd0',
			'or blanc'       => '#c8ccd0',
			'argenté'        => '#c8ccd0',
			'argentée'       => '#c8ccd0',
			'argent'         => '#c8ccd0',
			'argento'        => '#c8ccd0',
			'plateado'       => '#c8ccd0',
			'prateado'       => '#c8ccd0',
			'zilverkleurig'  => '#c8ccd0',
			'zilver'         => '#c8ccd0',
			'silber'         => '#c8ccd0',
			'silver'         => '#c8ccd0',
			'نقره‌ای'         => '#c8ccd0',
			'نقره ای'        => '#c8ccd0',
			'سیلور'          => '#c8ccd0',
			'فضي'            => '#c8ccd0',
			'gümüş'          => '#c8ccd0',
			'schwarz'        => '#18181b',
			'noir'           => '#18181b',
			'nero'           => '#18181b',
			'negro'          => '#18181b',
			'zwart'          => '#18181b',
			'preto'          => '#18181b',
			'czarny'         => '#18181b',
			'black'          => '#18181b',
			'مشکی'           => '#18181b',
			'سیاه'           => '#18181b',
			'أسود'           => '#18181b',
			'siyah'          => '#18181b',
			'weiß'           => '#ffffff',
			'weiss'          => '#ffffff',
			'blanc'          => '#ffffff',
			'blanche'        => '#ffffff',
			'bianco'         => '#ffffff',
			'blanco'         => '#ffffff',
			'wit'            => '#ffffff',
			'white'          => '#ffffff',
			'سفید'           => '#ffffff',
			'perlmutt'       => '#f4efe6',
			'nacre'          => '#f4efe6',
			'nacré'          => '#f4efe6',
			'madreperla'     => '#f4efe6',
			'nácar'          => '#f4efe6',
			'parelmoer'      => '#f4efe6',
			'صدفی'           => '#f4efe6',
			'champagner'     => '#e5d3b3',
			'champagne'      => '#e5d3b3',
			'شامپاینی'       => '#e5d3b3',
			'rouge'          => '#dc2626',
			'rosso'          => '#dc2626',
			'rojo'           => '#dc2626',
			'rood'           => '#dc2626',
			'rot'            => '#dc2626',
			'roter'          => '#dc2626',
			'red'            => '#dc2626',
			'قرمز'           => '#dc2626',
			'یاقوتی'         => '#9f1239',
			'زرشکی'          => '#881337',
			'bleu marine'    => '#1e3a5f',
			'azul marino'    => '#1e3a5f',
			'donkerblauw'    => '#1e3a5f',
			'سرمه‌ای'         => '#1e3a5f',
			'سرمه ای'        => '#1e3a5f',
			'bleu'           => '#2563eb',
			'blu'            => '#2563eb',
			'azul'           => '#2563eb',
			'blauw'          => '#2563eb',
			'blau'           => '#2563eb',
			'blue'           => '#2563eb',
			'آبی'            => '#2563eb',
			'türkis'         => '#06b6d4',
			'turquoise'      => '#06b6d4',
			'turchese'       => '#06b6d4',
			'turquesa'       => '#06b6d4',
			'فیروزه‌ای'       => '#06b6d4',
			'grün'           => '#16a34a',
			'vert'           => '#16a34a',
			'verde'          => '#16a34a',
			'groen'          => '#16a34a',
			'green'          => '#16a34a',
			'سبز'            => '#16a34a',
			'زمردی'          => '#047857',
			'rosa'           => '#f472b6',
			'rose'           => '#f472b6',
			'roze'           => '#f472b6',
			'pink'           => '#f472b6',
			'صورتی'          => '#f472b6',
			'lila'           => '#7c3aed',
			'violett'        => '#7c3aed',
			'violet'         => '#7c3aed',
			'viola'          => '#7c3aed',
			'violeta'        => '#7c3aed',
			'paars'          => '#7c3aed',
			'purple'         => '#7c3aed',
			'بنفش'           => '#7c3aed',
			'grau'           => '#71717a',
			'anthrazit'      => '#3f3f46',
			'anthracite'     => '#3f3f46',
			'gris'           => '#71717a',
			'grigio'         => '#71717a',
			'grijs'          => '#71717a',
			'grey'           => '#71717a',
			'gray'           => '#71717a',
			'طوسی'           => '#9ca3af',
			'خاکستری'        => '#71717a',
			'braun'          => '#6f4e37',
			'marron'         => '#6f4e37',
			'brun'           => '#6f4e37',
			'marrone'        => '#6f4e37',
			'marrón'         => '#6f4e37',
			'bruin'          => '#6f4e37',
			'brown'          => '#6f4e37',
			'قهوه‌ای'         => '#6f4e37',
			'قهوه ای'        => '#6f4e37',
			'beige'          => '#dfd3be',
			'crème'          => '#dfd3be',
			'بژ'             => '#dfd3be',
			'کرم'            => '#efe6d5',
			'bronze'         => '#a97142',
			'cuivré'         => '#b87333',
			'kupfer'         => '#b87333',
			'bronce'         => '#a97142',
			'برنزی'          => '#a97142',
			'مسی'            => '#b87333',
			'bicolore'       => '#c9b47c',
			'bicolor'        => '#c9b47c',
		);

		foreach ( $map as $word => $hex ) {
			if ( mb_strpos( $lower, $word, 0, 'UTF-8' ) !== false ) {
				return $hex;
			}
		}
		return '';
	}

	/**
	 * Smart Image Swatch Resolver.
	 *
	 * @param WP_Term $term Term object.
	 * @return string Image URL or empty string.
	 */
	public function resolve_term_image( $term ) {
		if ( ! $term || empty( $term->term_id ) ) {
			return '';
		}

		$image_keys = array(
			'image',
			'woodmart_image',
			'product_attribute_image',
			'wvs_product_attribute_image',
			'swatch_image',
			'thumbnail_id',
			'cfvsw_image',
			'vi_wpvs_terms_params',
		);

		foreach ( $image_keys as $key ) {
			$val = get_term_meta( $term->term_id, $key, true );
			if ( empty( $val ) ) {
				continue;
			}
			if ( is_array( $val ) ) {
				$att_id = ! empty( $val['id'] ) ? (int) $val['id'] : ( ! empty( $val['img_id'] ) ? (int) $val['img_id'] : 0 );
				if ( $att_id > 0 ) {
					$url = wp_get_attachment_image_url( $att_id, 'woocommerce_gallery_thumbnail' );
					if ( ! $url ) {
						$url = wp_get_attachment_image_url( $att_id, 'thumbnail' );
					}
					if ( $url ) {
						return $url;
					}
				}
				if ( ! empty( $val['url'] ) && is_string( $val['url'] ) ) {
					$raw_u = trim( $val['url'] );
					if ( 0 === strpos( $raw_u, '//' ) ) {
						$raw_u = ( is_ssl() ? 'https:' : 'http:' ) . $raw_u;
					} elseif ( 0 === strpos( $raw_u, '/' ) ) {
						$raw_u = home_url( $raw_u );
					}
					return esc_url_raw( $raw_u );
				}
			} elseif ( is_numeric( $val ) && (int) $val > 0 ) {
				$url = wp_get_attachment_image_url( (int) $val, 'woocommerce_gallery_thumbnail' );
				if ( ! $url ) {
					$url = wp_get_attachment_image_url( (int) $val, 'thumbnail' );
				}
				if ( $url ) {
					return $url;
				}
			} elseif ( is_string( $val ) ) {
				$raw_u = trim( $val );
				if ( 0 === strpos( $raw_u, '//' ) ) {
					$raw_u = ( is_ssl() ? 'https:' : 'http:' ) . $raw_u;
				} elseif ( 0 === strpos( $raw_u, '/' ) ) {
					$raw_u = home_url( $raw_u );
				}
				if ( filter_var( $raw_u, FILTER_VALIDATE_URL ) ) {
					return esc_url_raw( $raw_u );
				}
			}
		}

		return '';
	}
}
