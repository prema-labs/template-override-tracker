<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Prema_TemplateOverrideTracker_Plugin {
	private string $menu_slug = 'template-override-tracker';
	private string $nonce_action = 'prema_template_override_tracker_scan';
	private string $storage_option = 'prema_template_override_tracker_last_scan';

	private Prema_TemplateOverrideTracker_Scanner $scanner;

	public function __construct() {
		$this->scanner = new Prema_TemplateOverrideTracker_Scanner();

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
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

	public function enqueue_assets( string $hook ): void {
		if ( 'tools_page_' . $this->menu_slug !== $hook ) {
			return;
		}

		wp_register_script( $this->menu_slug . '-admin', '', array(), '0.2.0', true );
		wp_enqueue_script( $this->menu_slug . '-admin' );

		wp_add_inline_script(
			$this->menu_slug . '-admin',
			"document.addEventListener('click',function(e){if(!e.target.classList.contains('prema-copy-path')){return;}var path=e.target.getAttribute('data-path')||'';if(!path){return;}if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(path);}e.target.textContent='" . esc_js( __( 'Copiado!', 'template-override-tracker' ) ) . "';setTimeout(function(){e.target.textContent='" . esc_js( __( 'Copiar caminho', 'template-override-tracker' ) ) . "';},1400);});"
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permissao negada.', 'template-override-tracker' ) );
		}

		$notice = '';
		$error  = '';

		if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			$nonce = isset( $_POST['prema_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['prema_nonce'] ) ) : '';

			if ( ! wp_verify_nonce( $nonce, $this->nonce_action ) ) {
				$error = esc_html__( 'Falha na validacao de seguranca.', 'template-override-tracker' );
			} else {
				$scan_result = $this->scanner->scan();

				if ( ! empty( $scan_result['success'] ) ) {
					update_option( $this->storage_option, $scan_result, false );
					$notice = isset( $scan_result['message'] ) ? (string) $scan_result['message'] : '';
				} else {
					$error = isset( $scan_result['message'] ) ? (string) $scan_result['message'] : esc_html__( 'Erro ao executar a varredura.', 'template-override-tracker' );
				}
			}
		}

		$stored_scan = get_option( $this->storage_option, array() );
		if ( ! is_array( $stored_scan ) ) {
			$stored_scan = array();
		}

		$items  = isset( $stored_scan['items'] ) && is_array( $stored_scan['items'] ) ? $stored_scan['items'] : array();
		$counts = isset( $stored_scan['counts'] ) && is_array( $stored_scan['counts'] ) ? $stored_scan['counts'] : array(
			'ok'       => 0,
			'warning'  => 0,
			'critical' => 0,
		);

		$status_filter = isset( $_GET['status_filter'] ) ? sanitize_key( wp_unslash( $_GET['status_filter'] ) ) : '';
		$search        = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$instruction   = isset( $_GET['instruction'] ) ? sanitize_text_field( wp_unslash( $_GET['instruction'] ) ) : '';

		$items = $this->filter_items( $items, $status_filter, $search );

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Template Override Tracker', 'template-override-tracker' ) . '</h1>';
		echo '<p>' . esc_html__( 'Identifique templates WooCommerce sobrescritos e risco de incompatibilidade por versao.', 'template-override-tracker' ) . '</p>';

		if ( '' !== $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
		}

		if ( '' !== $notice ) {
			echo '<div class="notice notice-success"><p>' . esc_html( $notice ) . '</p></div>';
		}

		$this->render_instruction_box( $instruction );
		$this->render_scan_form();
		$this->render_scan_log( $stored_scan, $counts );
		$this->render_filters( $status_filter, $search );
		$this->render_table( $items );

		echo '</div>';
	}

	/**
	 * @param array<int,array<string,mixed>> $items Itens da varredura.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function filter_items( array $items, string $status_filter, string $search ): array {
		$valid_status = array( 'ok', 'warning', 'critical' );

		if ( in_array( $status_filter, $valid_status, true ) ) {
			$items = array_values(
				array_filter(
					$items,
					static function ( array $item ) use ( $status_filter ): bool {
						return isset( $item['status'] ) && $status_filter === (string) $item['status'];
					}
				)
			);
		}

		if ( '' !== $search ) {
			$items = array_values(
				array_filter(
					$items,
					static function ( array $item ) use ( $search ): bool {
						$file = isset( $item['file'] ) ? (string) $item['file'] : '';
						return false !== stripos( $file, $search );
					}
				)
			);
		}

		return $items;
	}

	private function render_scan_form(): void {
		echo '<form method="post" style="margin:16px 0;">';
		wp_nonce_field( $this->nonce_action, 'prema_nonce' );
		submit_button( esc_html__( 'Executar varredura', 'template-override-tracker' ), 'primary', 'submit', false );
		echo '</form>';
	}

	/**
	 * @param array<string,mixed> $stored_scan
	 * @param array<string,int>   $counts
	 */
	private function render_scan_log( array $stored_scan, array $counts ): void {
		$scanned_at = isset( $stored_scan['scanned_at'] ) ? (string) $stored_scan['scanned_at'] : '';

		echo '<div style="background:#fff;border:1px solid #dcdcde;padding:12px 14px;margin-bottom:16px;">';
		echo '<strong>' . esc_html__( 'Ultima varredura', 'template-override-tracker' ) . ':</strong> ';
		echo '' === $scanned_at ? esc_html__( 'Ainda nao executada.', 'template-override-tracker' ) : esc_html( $scanned_at );
		echo '<br>';
		echo '<span>' . esc_html__( 'OK:', 'template-override-tracker' ) . ' ' . esc_html( (string) ( $counts['ok'] ?? 0 ) ) . '</span> | ';
		echo '<span>' . esc_html__( 'Atencao:', 'template-override-tracker' ) . ' ' . esc_html( (string) ( $counts['warning'] ?? 0 ) ) . '</span> | ';
		echo '<span>' . esc_html__( 'Critico:', 'template-override-tracker' ) . ' ' . esc_html( (string) ( $counts['critical'] ?? 0 ) ) . '</span>';
		echo '</div>';
	}

	private function render_filters( string $status_filter, string $search ): void {
		echo '<form method="get" style="margin-bottom:16px;display:flex;gap:8px;align-items:center;">';
		echo '<input type="hidden" name="page" value="' . esc_attr( $this->menu_slug ) . '">';
		echo '<select name="status_filter">';
		echo '<option value="">' . esc_html__( 'Todos os status', 'template-override-tracker' ) . '</option>';
		echo '<option value="ok" ' . selected( $status_filter, 'ok', false ) . '>' . esc_html__( 'OK', 'template-override-tracker' ) . '</option>';
		echo '<option value="warning" ' . selected( $status_filter, 'warning', false ) . '>' . esc_html__( 'Atencao', 'template-override-tracker' ) . '</option>';
		echo '<option value="critical" ' . selected( $status_filter, 'critical', false ) . '>' . esc_html__( 'Critico', 'template-override-tracker' ) . '</option>';
		echo '</select>';
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Buscar por arquivo...', 'template-override-tracker' ) . '">';
		submit_button( esc_html__( 'Filtrar', 'template-override-tracker' ), 'secondary', '', false );
		echo '</form>';
	}

	/**
	 * @param array<int,array<string,mixed>> $items
	 */
	private function render_table( array $items ): void {
		echo '<table class="widefat striped">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Arquivo override', 'template-override-tracker' ) . '</th>';
		echo '<th>' . esc_html__( 'Origem', 'template-override-tracker' ) . '</th>';
		echo '<th>' . esc_html__( 'Versao no override', 'template-override-tracker' ) . '</th>';
		echo '<th>' . esc_html__( 'Versao atual no plugin', 'template-override-tracker' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'template-override-tracker' ) . '</th>';
		echo '<th>' . esc_html__( 'Acoes', 'template-override-tracker' ) . '</th>';
		echo '</tr></thead><tbody>';

		if ( empty( $items ) ) {
			echo '<tr><td colspan="6">' . esc_html__( 'Nenhum item encontrado. Execute a varredura para preencher a tabela.', 'template-override-tracker' ) . '</td></tr>';
			echo '</tbody></table>';
			return;
		}

		foreach ( $items as $item ) {
			$file             = isset( $item['file'] ) ? (string) $item['file'] : '';
			$absolute_path    = isset( $item['absolute_path'] ) ? (string) $item['absolute_path'] : '';
			$origin           = isset( $item['origin'] ) ? (string) $item['origin'] : 'n/a';
			$theme_scope      = isset( $item['theme_scope'] ) ? (string) $item['theme_scope'] : '';
			$override_version = isset( $item['override_version'] ) ? (string) $item['override_version'] : 'n/a';
			$plugin_version   = isset( $item['plugin_version'] ) ? (string) $item['plugin_version'] : 'n/a';
			$status           = isset( $item['status'] ) ? (string) $item['status'] : 'warning';
			$status_label     = $this->map_status_label( $status );

			$instruction_url = add_query_arg(
				array(
					'page'        => $this->menu_slug,
					'instruction' => $file,
				),
				admin_url( 'tools.php' )
			);

			echo '<tr>';
			echo '<td><code>' . esc_html( $file ) . '</code><br><small>' . esc_html( $theme_scope ) . '</small></td>';
			echo '<td>' . esc_html( $origin ) . '</td>';
			echo '<td>' . esc_html( $override_version ) . '</td>';
			echo '<td>' . esc_html( $plugin_version ) . '</td>';
			echo '<td><strong>' . esc_html( $status_label ) . '</strong></td>';
			echo '<td>';
			echo '<button type="button" class="button button-small prema-copy-path" data-path="' . esc_attr( $absolute_path ) . '">' . esc_html__( 'Copiar caminho', 'template-override-tracker' ) . '</button> ';
			echo '<a class="button button-small" href="' . esc_url( $instruction_url ) . '">' . esc_html__( 'Abrir instrucao de correcao', 'template-override-tracker' ) . '</a>';
			echo '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	private function render_instruction_box( string $instruction ): void {
		if ( '' === $instruction ) {
			return;
		}

		echo '<div class="notice notice-info" style="padding:10px 12px;margin:12px 0;">';
		echo '<p><strong>' . esc_html__( 'Instrucao de correcao', 'template-override-tracker' ) . '</strong></p>';
		echo '<p>' . esc_html__( 'Arquivo selecionado:', 'template-override-tracker' ) . ' <code>' . esc_html( $instruction ) . '</code></p>';
		echo '<ol style="margin-left:18px;">';
		echo '<li>' . esc_html__( 'Abra o arquivo no tema e compare com o template atual do WooCommerce.', 'template-override-tracker' ) . '</li>';
		echo '<li>' . esc_html__( 'Atualize marcacoes/estruturas depreciadas e mantenha apenas customizacoes necessarias.', 'template-override-tracker' ) . '</li>';
		echo '<li>' . esc_html__( 'Reexecute a varredura e confirme reducao de itens em atencao/critico.', 'template-override-tracker' ) . '</li>';
		echo '</ol>';
		echo '</div>';
	}

	private function map_status_label( string $status ): string {
		switch ( $status ) {
			case 'ok':
				return __( 'OK', 'template-override-tracker' );
			case 'critical':
				return __( 'Critico', 'template-override-tracker' );
			default:
				return __( 'Atencao', 'template-override-tracker' );
		}
	}
}
