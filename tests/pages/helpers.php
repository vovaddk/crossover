<?php
/**
 * Short names for building Elementor pages in PHP.
 *
 * @package Crossover
 */

namespace Crossover\Tests\Pages;

use Crossover\Run\Migrator;

/**
 * Names of the test pages that the active version of Elementor can build.
 *
 * @return string[]
 */
function names(): array {
	$names = array();
	foreach ( glob( __DIR__ . '/page-*.php' ) as $file ) {
		// Only read: running the recipe would create its pictures.
		preg_match( "/'since'\s*=>\s*'([\d.]+)'/", (string) file_get_contents( $file ), $since );
		if ( version_compare( ELEMENTOR_VERSION, $since[1], '>=' ) ) {
			$names[] = substr( basename( $file, '.php' ), 5 );
		}
	}
	return $names;
}

/**
 * Element id. The same page always gets the same ids.
 */
function id(): string {
	static $number = 0;
	++$number;
	return substr( md5( 'crossover' . $number ), 0, 7 );
}

/**
 * A widget.
 *
 * @param string               $type     Widget name.
 * @param array<string, mixed> $settings Settings.
 * @param array<int, mixed>    $children Nested elements.
 */
function widget( string $type, array $settings = array(), array $children = array() ): array {
	return array(
		'id'         => id(),
		'elType'     => 'widget',
		'widgetType' => $type,
		'settings'   => $settings,
		'elements'   => $children,
	);
}

/**
 * A container.
 *
 * @param array<string, mixed> $settings Settings.
 * @param array<int, mixed>    $children Elements.
 * @param bool                 $is_inner Whether it is inside another one.
 */
function container( array $settings, array $children, bool $is_inner = false ): array {
	return array(
		'id'       => id(),
		'elType'   => 'container',
		'isInner'  => $is_inner,
		'settings' => $settings,
		'elements' => $children,
	);
}

/**
 * A section with columns.
 *
 * @param array<string, mixed> $settings Settings.
 * @param array<int, mixed>    $columns  Columns from `column()`.
 * @param bool                 $is_inner Whether it is an inner section.
 */
function section( array $settings, array $columns, bool $is_inner = false ): array {
	return array(
		'id'       => id(),
		'elType'   => 'section',
		'isInner'  => $is_inner,
		'settings' => $settings,
		'elements' => $columns,
	);
}

/**
 * A column.
 *
 * @param float                $size     Width in percent.
 * @param array<int, mixed>    $children Elements.
 * @param array<string, mixed> $settings Settings.
 */
function column( float $size, array $children, array $settings = array() ): array {
	return array(
		'id'       => id(),
		'elType'   => 'column',
		'isInner'  => false,
		'settings' => array(
			'_column_size' => (int) $size,
			// Elementor has classes for these widths only; other ones are written as an own size.
			'_inline_size' => in_array( $size, array( 25.0, 50.0, 100.0 ), true ) ? null : $size,
		) + $settings,
		'elements' => $children,
	);
}

/**
 * A slider value.
 *
 * @param float|string $size Number.
 * @param string       $unit Unit.
 */
function size( $size, string $unit = 'px' ): array {
	return array(
		'unit'  => $unit,
		'size'  => $size,
		'sizes' => array(),
	);
}

/**
 * Four sides.
 *
 * @param float|string $top    Top.
 * @param float|string $right  Right.
 * @param float|string $bottom Bottom.
 * @param float|string $left   Left.
 * @param string       $unit   Unit.
 */
function sides( $top, $right, $bottom, $left, string $unit = 'px' ): array {
	return array(
		'unit'     => $unit,
		'top'      => (string) $top,
		'right'    => (string) $right,
		'bottom'   => (string) $bottom,
		'left'     => (string) $left,
		'isLinked' => $top === $right && $right === $bottom && $bottom === $left,
	);
}

/**
 * A gap in the format of the running version.
 *
 * @param int $row    Between rows.
 * @param int $column Between columns.
 */
function gap( int $row, int $column ): array {
	if ( version_compare( ELEMENTOR_VERSION, '3.17', '<' ) ) {
		return size( $column );
	}
	return array(
		'unit'     => 'px',
		'row'      => (string) $row,
		'column'   => (string) $column,
		'isLinked' => $row === $column,
	);
}

/**
 * A link.
 *
 * @param string $url      Address.
 * @param bool   $external Whether it opens in a new tab.
 */
function link( string $url, bool $external = false ): array {
	return array(
		'url'               => $url,
		'is_external'       => $external ? 'on' : '',
		'nofollow'          => '',
		'custom_attributes' => '',
	);
}

/**
 * A picture in the media library: soft shapes in two colours.
 *
 * @param string $name   File name.
 * @param string $alt    Alternative text.
 * @param int    $width  Width.
 * @param int    $height Height.
 */
function picture( string $name, string $alt, int $width = 1200, int $height = 800 ): array {
	$found = get_posts(
		array(
			'post_type'   => 'attachment',
			'name'        => $name,
			'post_status' => 'inherit',
			'numberposts' => 1,
		)
	);
	if ( $found ) {
		return array(
			'id'  => $found[0]->ID,
			'url' => wp_get_attachment_url( $found[0]->ID ),
			'alt' => $alt,
		);
	}
	mt_srand( crc32( $name ) );
	$image = imagecreatetruecolor( $width, $height );
	$from  = array( mt_rand( 20, 90 ), mt_rand( 60, 130 ), mt_rand( 110, 180 ) );
	$to    = array( mt_rand( 210, 250 ), mt_rand( 150, 210 ), mt_rand( 110, 170 ) );
	for ( $y = 0; $y < $height; $y++ ) {
		$part  = $y / $height;
		$color = imagecolorallocate( $image, (int) ( $from[0] + ( $to[0] - $from[0] ) * $part ), (int) ( $from[1] + ( $to[1] - $from[1] ) * $part ), (int) ( $from[2] + ( $to[2] - $from[2] ) * $part ) );
		imageline( $image, 0, $y, $width, $y, $color );
	}
	for ( $shape = 0; $shape < 7; $shape++ ) {
		$color = imagecolorallocatealpha( $image, mt_rand( 0, 255 ), mt_rand( 80, 255 ), mt_rand( 80, 255 ), 85 );
		$round = mt_rand( (int) ( $height / 6 ), (int) ( $height / 1.4 ) );
		imagefilledellipse( $image, mt_rand( 0, $width ), mt_rand( 0, $height ), $round, $round, $color );
	}
	ob_start();
	imagejpeg( $image, null, 82 );
	$upload = wp_upload_bits( $name . '.jpg', null, ob_get_clean() );
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = wp_insert_attachment(
		array(
			'post_title'     => $name,
			'post_name'      => $name,
			'post_mime_type' => 'image/jpeg',
			'post_excerpt'   => 'Picture: ' . $alt,
		),
		$upload['file']
	);
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	return array(
		'id'  => $id,
		'url' => $upload['url'],
		'alt' => $alt,
	);
}

/**
 * Site colours and fonts of a made-up studio.
 */
function kit(): void {
	$id       = (int) get_option( 'elementor_active_kit' );
	$settings = get_post_meta( $id, '_elementor_page_settings', true );
	$settings = is_array( $settings ) ? $settings : array();
	$color    = static function ( $id, $title, $value ) {
		return array(
			'_id'   => $id,
			'title' => $title,
			'color' => $value,
		);
	};
	$font     = static function ( $id, $title, $family, $weight ) {
		return array(
			'_id'                    => $id,
			'title'                  => $title,
			'typography_typography'  => 'custom',
			'typography_font_family' => $family,
			'typography_font_weight' => $weight,
		);
	};

	$settings['system_colors']     = array(
		$color( 'primary', 'Primary', '#12355B' ),
		$color( 'secondary', 'Secondary', '#54595F' ),
		$color( 'text', 'Text', '#3D4451' ),
		$color( 'accent', 'Accent', '#C8553D' ),
	);
	$settings['custom_colors']     = array( $color( 'c0ffee1', 'Sand', '#F6EFE4' ) );
	$settings['system_typography'] = array(
		$font( 'primary', 'Primary', 'Georgia', '600' ),
		$font( 'secondary', 'Secondary', 'Georgia', '400' ),
		$font( 'text', 'Text', 'Arial', '400' ),
		$font( 'accent', 'Accent', 'Arial', '600' ),
	);
	update_post_meta( $id, '_elementor_page_settings', $settings );
	variables();
}

/**
 * Makes V4 variables with the code of Elementor itself, where it has them. The ids are those the pages use.
 */
function variables(): void {
	$name = '\Elementor\Modules\Variables\Storage\Variables_Repository';
	if ( ! class_exists( $name ) || ! class_exists( '\Elementor\Modules\Variables\Adapters\Prop_Type_Adapter' ) ) {
		return;
	}
	$kit   = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
	$store = new $name( $kit );
	$all   = $store->load();
	$rows  = array(
		'e-gv-1a2b3c1' => array( 'global-color-variable', 'deep-water', '#0B4F6C' ),
		'e-gv-1a2b3c2' => array( 'global-font-variable', 'story-font', 'Georgia' ),
	);
	foreach ( $rows as $id => list( $type, $label, $value ) ) {
		if ( ! $all->get( $id ) ) {
			$all->add_variable(
				\Elementor\Modules\Variables\Storage\Entities\Variable::create_new(
					array(
						'id'    => $id,
						'type'  => $type,
						'label' => $label,
						'value' => $value,
						'order' => count( $all->all() ) + 1,
					)
				)
			);
		}
	}
	$store->save( $all );
}

/**
 * Switches an experiment of Elementor on.
 *
 * @param string $feature Experiment name.
 */
function enable( string $feature ): void {
	update_option( 'elementor_experiment-' . $feature, 'active' );
}

/**
 * Saves a page with the save function of Elementor.
 *
 * @param string               $name Page name.
 * @param array<string, mixed> $page Page: `title`, `template`, `elements`, `settings`.
 */
function save( string $name, array $page ): int {
	foreach ( get_posts(
		array(
			'post_type'   => 'page',
			'name'        => $name,
			'post_status' => 'any',
			'numberposts' => 5,
		)
	) as $old ) {
		// A draft outlives its page on purpose, because somebody may have worked on it. Here it is only in the way.
		$draft = Migrator::draft_of( $old->ID );
		if ( $draft ) {
			wp_delete_post( $draft, true );
		}
		wp_delete_post( $old->ID, true );
	}
	$id = wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_title'  => $page['title'],
			'post_name'   => $name,
			'post_status' => 'publish',
		)
	);
	update_post_meta( $id, '_elementor_edit_mode', 'builder' );
	update_post_meta( $id, '_elementor_template_type', 'wp-page' );
	update_post_meta( $id, '_wp_page_template', $page['template'] ?? 'elementor_header_footer' );
	if ( ! empty( $page['raw'] ) ) {
		update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
		update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $page['elements'] ) ) );
		return $id;
	}
	$document = \Elementor\Plugin::$instance->documents->get( $id, false );
	$document->save(
		array(
			'elements' => $page['elements'],
			'settings' => $page['settings'] ?? array(),
		)
	);
	return $id;
}
