<?php
/**
 * WooCommerce product access through the CRUD API.
 *
 * @package SeedreamStudio
 */

namespace SeedreamStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Paginated product search and product details. Uses wc_get_products()/WC_Product only.
 */
class Product_Manager {

	/**
	 * Searches products by name, SKU, ID and/or category with pagination.
	 *
	 * @param string $search   Search term (name or SKU; "#123" or numeric = ID).
	 * @param int    $category Product category term ID.
	 * @param int    $page     Page.
	 * @param int    $per_page Per page (max 50).
	 * @return array{items:array<int,array<string,mixed>>,total:int,pages:int}
	 */
	public function search( string $search, int $category, int $page, int $per_page ): array {
		$per_page = max( 1, min( 50, $per_page ) );
		$page     = max( 1, $page );
		$search   = trim( $search );

		$args = array(
			'status'   => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'type'     => array_keys( wc_get_product_types() ),
			'limit'    => $per_page,
			'page'     => $page,
			'paginate' => true,
			'orderby'  => 'date',
			'order'    => 'DESC',
			'return'   => 'objects',
		);

		if ( $category > 0 ) {
			$term = get_term( $category, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$args['category'] = array( $term->slug );
			}
		}

		// Exact ID lookup.
		$id_term = ltrim( $search, '#' );
		if ( '' !== $search && ctype_digit( $id_term ) ) {
			$product = wc_get_product( (int) $id_term );
			$items   = array();
			if ( $product && Capabilities::can_edit_product( $product->get_id() ) && ! $product->get_parent_id() ) {
				$items[] = $this->summary( $product );
			}
			if ( $items ) {
				return array(
					'items' => $items,
					'total' => 1,
					'pages' => 1,
				);
			}
		}

		$found_ids = array();
		if ( '' !== $search ) {
			// SKU match (partial) via the data store, then name search.
			$data_store = \WC_Data_Store::load( 'product' );
			$sku_ids    = method_exists( $data_store, 'search_products' )
				? array_map( 'intval', (array) $data_store->search_products( wc_clean( $search ), '', true, true, null, null, null ) )
				: array();
			$found_ids  = array_values( array_filter( $sku_ids ) );
			if ( ! $found_ids ) {
				return array(
					'items' => array(),
					'total' => 0,
					'pages' => 0,
				);
			}
			// Variations resolve to their parent product.
			$parents = array();
			foreach ( $found_ids as $id ) {
				$parent    = wp_get_post_parent_id( $id );
				$parents[] = $parent ? $parent : $id;
			}
			$args['include'] = array_values( array_unique( $parents ) );
		}

		$result = wc_get_products( $args );
		$items  = array();
		foreach ( $result->products as $product ) {
			if ( Capabilities::can_edit_product( $product->get_id() ) ) {
				$items[] = $this->summary( $product );
			}
		}

		return array(
			'items' => $items,
			'total' => (int) $result->total,
			'pages' => (int) $result->max_num_pages,
		);
	}

	/**
	 * Compact representation for lists.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string,mixed>
	 */
	public function summary( \WC_Product $product ): array {
		$image_id = (int) $product->get_image_id();
		return array(
			'id'          => $product->get_id(),
			'name'        => wp_strip_all_tags( $product->get_name() ),
			'sku'         => (string) $product->get_sku(),
			'status'      => $product->get_status(),
			'type'        => $product->get_type(),
			'image_id'    => $image_id,
			'thumb'       => $image_id ? (string) wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '',
			'gallery_ids' => array_map( 'intval', $product->get_gallery_image_ids() ),
		);
	}

	/**
	 * Detailed representation for the studio.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string,mixed>
	 */
	public function details( \WC_Product $product ): array {
		$summary  = $this->summary( $product );
		$original = (int) get_post_meta( $product->get_id(), Media_Manager::META_ORIGINAL_IMAGE, true );

		$images = array();
		if ( $summary['image_id'] ) {
			$images[] = Media_Manager::image_payload( $summary['image_id'], 'featured' );
		}
		foreach ( $summary['gallery_ids'] as $gid ) {
			if ( $gid !== $summary['image_id'] ) {
				$images[] = Media_Manager::image_payload( $gid, 'gallery' );
			}
		}

		$terms = get_the_terms( $product->get_id(), 'product_cat' );

		return array_merge(
			$summary,
			array(
				'images'             => array_values( array_filter( $images ) ),
				'original_image_id'  => $original ? $original : $summary['image_id'],
				'original_image'     => Media_Manager::image_payload( $original ? $original : $summary['image_id'], 'original' ),
				'has_saved_original' => (bool) $original,
				'edit_link'          => (string) get_edit_post_link( $product->get_id(), 'raw' ),
				'permalink'          => (string) get_permalink( $product->get_id() ),
				'categories'         => is_array( $terms ) ? array_map( static fn( $t ) => $t->name, $terms ) : array(),
				'short_description'  => wp_trim_words( wp_strip_all_tags( $product->get_short_description() ), 30 ),
			)
		);
	}

	/**
	 * Product categories for filters.
	 *
	 * @return array<int,array{id:int,name:string,count:int}>
	 */
	public function categories(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 500,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		return array_map(
			static fn( $t ) => array(
				'id'    => (int) $t->term_id,
				'name'  => html_entity_decode( $t->name, ENT_QUOTES ),
				'count' => (int) $t->count,
			),
			$terms
		);
	}
}
