# Template Override Tracker

Plugin WordPress MVP para identificar templates WooCommerce sobrescritos no tema e indicar risco de incompatibilidade por versao.

## Escopo do MVP
- Tela unica em `Ferramentas > Template Override Tracker`.
- Varredura manual de overrides WooCommerce no tema ativo.
- Tabela com colunas:
  - arquivo override
  - origem (plugin)
  - versao no override
  - versao atual no plugin
  - status (`OK`, `Atencao`, `Critico`)
- Filtro por status e busca por nome de arquivo.
- Acoes rapidas por item:
  - copiar caminho do arquivo
  - abrir instrucao de correcao
- Log da ultima varredura com data/hora e totais por status.

## Requisitos
- WordPress 6.4+
- PHP 8.1+
- WooCommerce ativo (ou pasta de templates disponivel em `wp-content/plugins/woocommerce/templates`)

## Instalacao
1. Copie a pasta do plugin para `wp-content/plugins/template-override-tracker`.
2. Ative o plugin no painel WordPress.
3. Acesse `Ferramentas > Template Override Tracker`.
4. Clique em `Executar varredura`.

## Seguranca aplicada no MVP
- Verificacao de capability `manage_options` para acesso e execucao.
- Nonce em submissao da varredura.
- Sanitizacao de entradas (`GET`/`POST`) e escaping de saida na interface.

## Estrutura
- `template-override-tracker.php`: bootstrap do plugin
- `includes/class-template-override-tracker.php`: tela admin, filtros, tabela, acoes e log
- `includes/class-template-override-tracker-scanner.php`: scanner de overrides e comparacao de versoes
- `manual.txt`: guia rapido de uso
- `CHANGELOG.md`: historico de versoes
