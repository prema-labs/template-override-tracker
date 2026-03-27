<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Prema_TemplateOverrideTracker_Plugin {
	private string $menu_slug = 'template-override-tracker';
	private string $nonce_action = 'template-override-tracker_run';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
	}

	public function register_menu(): void {
		add_management_page(
			esc_html__( 'Template Override Tracker', 'template-override-tracker' ),
			esc_html__( 'Template Override Tracker', 'template-override-tracker' ),
			'manage_options',
			$this->menu_slug,
			array( $this, 'render_page' )
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permissao negada.', 'template-override-tracker' ) );
		}

		$result = null;
		$error  = '';

		if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			$nonce = isset( $_POST['prema_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['prema_nonce'] ) ) : '';

			if ( ! wp_verify_nonce( $nonce, $this->nonce_action ) ) {
				$error = esc_html__( 'Falha na validacao de seguranca.', 'template-override-tracker' );
			} else {
				$result = $this->run_feature();
			}
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Template Override Tracker', 'template-override-tracker' ) . '</h1>';
		echo '<p>' . esc_html__( 'Lista arquivos de tema filho que sobrescrevem o tema pai.', 'template-override-tracker' ) . '</p>';

		if ( '' !== $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
		}

		echo '<form method="post">';
		wp_nonce_field( $this->nonce_action, 'prema_nonce' );
		submit_button( esc_html__( 'Executar verificacao', 'template-override-tracker' ) );
		echo '</form>';

		if ( is_array( $result ) ) {
			echo '<h2>' . esc_html__( 'Resultado', 'template-override-tracker' ) . '</h2>';
			echo '<ul style="list-style:disc;padding-left:20px;">';
			foreach ( $result as $line ) {
				echo '<li>' . esc_html( (string) $line ) . '</li>';
			}
			echo '</ul>';
		}

		echo '</div>';
	}

	private function run_feature(): array {
		global $wpdb;
		$now = current_time( 'timestamp' );

		switch ( $this->menu_slug ) {
			case 'fatal-error-translator':
				return array(
					'Use este plugin para padronizar triagem de falhas.',
					'Checklist: validar logs em wp-content/debug.log.',
					'Checklist: confirmar versao de PHP e plugins criticos.',
				);

			case 'hook-explorer-visual':
				$hooks = is_array( $GLOBALS['wp_filter'] ?? null ) ? array_keys( $GLOBALS['wp_filter'] ) : array();
				return array(
					'Hooks carregados: ' . count( $hooks ),
					'Primeiros 10 hooks: ' . implode( ', ', array_slice( $hooks, 0, 10 ) ),
				);

			case 'wp-query-inspector-lite':
				$num = isset( $wpdb->num_queries ) ? (int) $wpdb->num_queries : 0;
				return array(
					'Consultas executadas nesta requisicao: ' . $num,
					'Constante SAVEQUERIES ativa: ' . ( defined( 'SAVEQUERIES' ) && SAVEQUERIES ? 'sim' : 'nao' ),
				);

			case 'nonce-capability-guard':
				return array(
					'Capability manage_options disponivel: ' . ( current_user_can( 'manage_options' ) ? 'sim' : 'nao' ),
					'Nonce de execucao validado com sucesso.',
				);

			case 'rest-endpoint-tester':
				if ( ! class_exists( 'WP_REST_Request' ) ) {
					return array( 'REST API indisponivel nesta instalacao.' );
				}
				$request  = new WP_REST_Request( 'GET', '/wp/v2/types' );
				$response = rest_do_request( $request );
				return array( 'Status da chamada /wp/v2/types: ' . (int) $response->get_status() );

			case 'option-bloat-finder':
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT option_name, LENGTH(option_value) AS size FROM {$wpdb->options} WHERE autoload = %s ORDER BY size DESC LIMIT 5",
						'yes'
					),
					ARRAY_A
				);
				if ( empty( $rows ) ) {
					return array( 'Nenhuma opcao autoload encontrada.' );
				}
				$out = array();
				foreach ( $rows as $row ) {
					$out[] = $row['option_name'] . ' (' . (int) $row['size'] . ' bytes)';
				}
				return $out;

			case 'cron-drift-monitor':
				$cron = _get_cron_array();
				if ( empty( $cron ) ) {
					return array( 'Nenhum evento cron agendado.' );
				}
				$timestamps = array_keys( $cron );
				sort( $timestamps );
				$next  = (int) $timestamps[0];
				$drift = max( 0, $now - $next );
				return array(
					'Proximo agendamento (UTC): ' . gmdate( 'Y-m-d H:i:s', $next ),
					'Drift estimado: ' . $drift . ' segundos',
				);

			case 'migration-dry-run-assistant':
				$site_name = (string) get_option( 'blogname', '' );
				return array(
					'Dry run ativo: nenhuma escrita em banco foi realizada.',
					'Valor atual de blogname: ' . $site_name,
					'Valor simulado: ' . $site_name . ' [MIGRATION-DRY-RUN]',
				);

			case 'plugin-conflict-detector':
				if ( ! function_exists( 'get_plugins' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}
				$plugins = get_plugins();
				$names   = array();
				foreach ( $plugins as $file => $data ) {
					$name = sanitize_text_field( (string) ( $data['Name'] ?? $file ) );
					$names[ $name ] = ( $names[ $name ] ?? 0 ) + 1;
				}
				$duplicates = array_filter( $names, static fn( $count ) => $count > 1 );
				return empty( $duplicates )
					? array( 'Nenhum nome de plugin duplicado encontrado.' )
					: array_map( static fn( $name, $count ) => $name . ' (' . $count . ')', array_keys( $duplicates ), $duplicates );

			case 'role-permission-diff':
				$roles = wp_roles()->roles;
				$keys  = array_keys( $roles );
				if ( count( $keys ) < 2 ) {
					return array( 'E necessario ao menos 2 roles para comparar.' );
				}
				$a      = $roles[ $keys[0] ]['capabilities'] ?? array();
				$b      = $roles[ $keys[1] ]['capabilities'] ?? array();
				$only_a = array_diff_key( $a, $b );
				$only_b = array_diff_key( $b, $a );
				return array(
					'Role A: ' . $keys[0] . ' | caps exclusivas: ' . count( $only_a ),
					'Role B: ' . $keys[1] . ' | caps exclusivas: ' . count( $only_b ),
				);

			case 'template-override-tracker':
				$child    = get_stylesheet_directory();
				$parent   = get_template_directory();
				$overrides = array();
				if ( is_dir( $child ) && is_dir( $parent ) ) {
					$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $child ) );
					foreach ( $iterator as $file ) {
						if ( ! $file->isFile() ) {
							continue;
						}
						$relative = ltrim( str_replace( $child, '', $file->getPathname() ), '/\\' );
						if ( file_exists( $parent . '/' . $relative ) ) {
							$overrides[] = $relative;
						}
					}
				}
				return empty( $overrides ) ? array( 'Nenhum override detectado.' ) : array_slice( $overrides, 0, 20 );

			case 'shortcode-mapper':
				$posts = get_posts(
					array(
						'post_type'      => 'any',
						'post_status'    => 'publish',
						'posts_per_page' => 30,
					)
				);
				$counts = array();
				foreach ( $posts as $post ) {
					if ( preg_match_all( '/\\[([a-zA-Z0-9_\-]+)/', (string) $post->post_content, $matches ) ) {
						foreach ( $matches[1] as $code ) {
							$counts[ $code ] = ( $counts[ $code ] ?? 0 ) + 1;
						}
					}
				}
				arsort( $counts );
				if ( empty( $counts ) ) {
					return array( 'Nenhum shortcode encontrado em 30 posts analisados.' );
				}
				$top = array_slice( $counts, 0, 10, true );
				$out = array();
				foreach ( $top as $shortcode => $count ) {
					$out[] = $shortcode . ': ' . $count;
				}
				return $out;

			case 'block-dependency-checker':
				$posts = get_posts(
					array(
						'post_type'      => 'any',
						'post_status'    => 'publish',
						'posts_per_page' => 20,
					)
				);
				$blocks = array();
				foreach ( $posts as $post ) {
					$parsed = parse_blocks( (string) $post->post_content );
					foreach ( $parsed as $block ) {
						$name = sanitize_text_field( (string) ( $block['blockName'] ?? '' ) );
						if ( '' !== $name ) {
							$blocks[ $name ] = ( $blocks[ $name ] ?? 0 ) + 1;
						}
					}
				}
				arsort( $blocks );
				if ( empty( $blocks ) ) {
					return array( 'Nenhum bloco detectado.' );
				}
				$out = array();
				foreach ( array_slice( $blocks, 0, 10, true ) as $name => $count ) {
					$out[] = $name . ': ' . $count;
				}
				return $out;

			case 'safe-update-sandbox':
				$upload    = wp_get_upload_dir();
				$path      = trailingslashit( $upload['basedir'] ) . 'prema-safe-update-backups';
				$can_write = wp_mkdir_p( $path ) && is_writable( $path );
				return array(
					'Diretorio de backup: ' . $path,
					'Escrita disponivel: ' . ( $can_write ? 'sim' : 'nao' ),
				);

			case 'db-table-health-check':
				$tables = $wpdb->get_col( "SHOW TABLES LIKE '{$wpdb->prefix}%'" );
				if ( empty( $tables ) ) {
					return array( 'Nenhuma tabela encontrada.' );
				}
				$out = array();
				foreach ( array_slice( $tables, 0, 8 ) as $table ) {
					$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
					$out[] = $table . ': ' . $count . ' linhas';
				}
				return $out;

			case 'form-submission-replay':
				$payload = array(
					'site'      => home_url(),
					'timestamp' => gmdate( 'c' ),
				);
				return array(
					'Replay controlado pronto para uso administrativo.',
					'Payload de exemplo: ' . wp_json_encode( $payload ),
				);

			case 'admin-notice-manager':
				$option = get_option( 'prema_admin_notice_manager_message', '' );
				if ( '' === $option ) {
					update_option( 'prema_admin_notice_manager_message', 'Aviso MVP ativo.' );
					$option = 'Aviso MVP ativo.';
				}
				return array( 'Mensagem atual: ' . $option );

			case 'transients-debug-panel':
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 10",
						'_transient_%'
					),
					ARRAY_A
				);
				if ( empty( $rows ) ) {
					return array( 'Nenhum transient encontrado.' );
				}
				return array_map( static fn( $row ) => (string) $row['option_name'], $rows );

			case 'media-usage-auditor':
				$attachments = get_posts(
					array(
						'post_type'      => 'attachment',
						'post_status'    => 'inherit',
						'posts_per_page' => 20,
						'fields'         => 'ids',
					)
				);
				if ( empty( $attachments ) ) {
					return array( 'Nenhuma midia para auditoria.' );
				}
				$unused = 0;
				foreach ( $attachments as $attachment_id ) {
					$url = wp_get_attachment_url( (int) $attachment_id );
					if ( ! $url ) {
						continue;
					}
					$found = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s LIMIT 1",
							'%' . $wpdb->esc_like( (string) $url ) . '%'
						)
					);
					if ( null === $found ) {
						++$unused;
					}
				}
				return array( 'Anexos analisados: ' . count( $attachments ), 'Possivel sem uso: ' . $unused );

			case 'beginner-dev-checklist':
				return array(
					'1) WP_DEBUG e WP_DEBUG_LOG revisados.',
					'2) Nonce e capability aplicados em formularios.',
					'3) Sanitizacao e escaping conferidos.',
					'4) Backup antes de deploy confirmado.',
				);

			default:
				return array( 'Funcionalidade nao definida.' );
		}
	}
}
