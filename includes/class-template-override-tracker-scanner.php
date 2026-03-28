<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Prema_TemplateOverrideTracker_Scanner {
	/**
	 * Executa a varredura de overrides do WooCommerce no tema ativo.
	 *
	 * @return array<string,mixed>
	 */
	public function scan(): array {
		$templates_dir = $this->get_woocommerce_templates_dir();

		if ( '' === $templates_dir || ! is_dir( $templates_dir ) ) {
			return array(
				'success' => false,
				'message' => __( 'WooCommerce nao encontrado ou diretorio de templates indisponivel.', 'template-override-tracker' ),
				'items'   => array(),
				'counts'  => $this->get_empty_counts(),
			);
		}

		$items = array();

		foreach ( $this->get_theme_scan_roots() as $root ) {
			$files = $this->collect_template_files( $root['path'] );

			foreach ( $files as $relative_path => $override_path ) {
				$plugin_path = $templates_dir . '/' . $relative_path;

				if ( ! file_exists( $plugin_path ) || ! is_file( $plugin_path ) ) {
					continue;
				}

				$override_version = $this->extract_template_version( $override_path );
				$plugin_version   = $this->extract_template_version( $plugin_path );
				$status           = $this->resolve_status( $override_version, $plugin_version );

				$items[] = array(
					'file'             => $relative_path,
					'absolute_path'    => $override_path,
					'origin'           => 'WooCommerce',
					'theme_scope'      => $root['label'],
					'override_version' => '' === $override_version ? 'n/a' : $override_version,
					'plugin_version'   => '' === $plugin_version ? 'n/a' : $plugin_version,
					'status'           => $status,
				);
			}
		}

		$counts = $this->get_empty_counts();

		foreach ( $items as $item ) {
			$status = isset( $item['status'] ) ? (string) $item['status'] : 'warning';
			if ( isset( $counts[ $status ] ) ) {
				$counts[ $status ]++;
			}
		}

		usort(
			$items,
			static function ( array $left, array $right ): int {
				return strcmp( (string) $left['file'], (string) $right['file'] );
			}
		);

		return array(
			'success'    => true,
			'message'    => __( 'Varredura concluida com sucesso.', 'template-override-tracker' ),
			'scanned_at' => current_time( 'mysql' ),
			'items'      => $items,
			'counts'     => $counts,
			'total'      => count( $items ),
		);
	}

	private function get_woocommerce_templates_dir(): string {
		if ( defined( 'WC_PLUGIN_FILE' ) ) {
			return trailingslashit( dirname( WC_PLUGIN_FILE ) ) . 'templates';
		}

		$default_path = trailingslashit( WP_PLUGIN_DIR ) . 'woocommerce/templates';

		if ( is_dir( $default_path ) ) {
			return $default_path;
		}

		return '';
	}

	/**
	 * @return array<int,array{path:string,label:string}>
	 */
	private function get_theme_scan_roots(): array {
		$roots = array();

		$stylesheet_path = trailingslashit( get_stylesheet_directory() ) . 'woocommerce';
		if ( is_dir( $stylesheet_path ) ) {
			$roots[] = array(
				'path'  => $stylesheet_path,
				'label' => __( 'Tema ativo', 'template-override-tracker' ),
			);
		}

		$template_path = trailingslashit( get_template_directory() ) . 'woocommerce';
		if ( get_stylesheet_directory() !== get_template_directory() && is_dir( $template_path ) ) {
			$roots[] = array(
				'path'  => $template_path,
				'label' => __( 'Tema pai', 'template-override-tracker' ),
			);
		}

		return $roots;
	}

	/**
	 * @param string $root_path Caminho base de varredura.
	 *
	 * @return array<string,string>
	 */
	private function collect_template_files( string $root_path ): array {
		$files = array();

		if ( ! is_dir( $root_path ) ) {
			return $files;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $root_path, FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( ! $file instanceof SplFileInfo || ! $file->isFile() ) {
				continue;
			}

			$extension = strtolower( $file->getExtension() );
			if ( ! in_array( $extension, array( 'php', 'html' ), true ) ) {
				continue;
			}

			$absolute = $file->getPathname();
			$relative = ltrim( str_replace( $root_path, '', $absolute ), '/\\' );

			if ( '' === $relative ) {
				continue;
			}

			$files[ $relative ] = $absolute;
		}

		return $files;
	}

	private function extract_template_version( string $path ): string {
		if ( ! is_readable( $path ) ) {
			return '';
		}

		$content = file_get_contents( $path );
		if ( false === $content ) {
			return '';
		}

		if ( preg_match( '/@version\\s+([^\\s*]+)/i', $content, $matches ) ) {
			return sanitize_text_field( (string) $matches[1] );
		}

		return '';
	}

	private function resolve_status( string $override_version, string $plugin_version ): string {
		if ( '' === $override_version || '' === $plugin_version ) {
			return 'warning';
		}

		if ( $override_version === $plugin_version ) {
			return 'ok';
		}

		if ( version_compare( $override_version, $plugin_version, '<' ) ) {
			return 'critical';
		}

		return 'warning';
	}

	/**
	 * @return array<string,int>
	 */
	private function get_empty_counts(): array {
		return array(
			'ok'       => 0,
			'warning'  => 0,
			'critical' => 0,
		);
	}
}
