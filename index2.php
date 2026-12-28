<?php
// O roteador imprime o HTML da página ANTES de incluir a view, então qualquer
// header('Location: ...') dentro de uma view falharia com "headers already sent".
// Com o buffer ligado, a saída só é enviada no fim e o redirecionamento funciona.
ob_start();

date_default_timezone_set('America/Sao_Paulo');

require_once __DIR__ . '/banco.php';

$dados_usuario['permissao'] = '';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Verificar se precisa alterar senha, se precisa ficar redirecionando o usuario para tela de alterar senha
if (isset($_SESSION['precisa_alterar_senha']) && $_SESSION['precisa_alterar_senha'] === 1) {
    // Permitir acesso apenas à página de alteração de senha
    $arquivo_atual = basename($_SERVER['SCRIPT_NAME']);
    if ($arquivo_atual !== 'alterar_senha.php') {
        header('Location: '.$url_base.'/views/user/alterar_senha.php');
        exit;
    }
}

// =========================================================================
// ROTEADOR — mapa de URL amigável => arquivo de conteúdo (dentro de views/)
// 'auth'  => true exige usuário logado
// 'admin' => true exige permissao = 'Admin'
//
// Para adicionar uma página nova ao roteador, basta acrescentar uma linha aqui;
// não precisa mexer em mais nada.
// =========================================================================
$paginas_disponiveis = [
    'inicio'                => ['arquivo' => 'inicio',              'auth' => false, 'admin' => false],

    // Consultar a lista de materiais e preços é liberado; cadastrar e editar
    // exige Admin, conferido de novo em material.gerenciar no endpoint.
    'materiais'             => ['arquivo' => 'material/index',      'auth' => true,  'admin' => false],
    'materiais/novo'        => ['arquivo' => 'material/create',     'auth' => true,  'admin' => true],
    'materiais/editar'      => ['arquivo' => 'material/edit',       'auth' => true,  'admin' => true],
    // A checagem de permissão fica em components/permissoes.php, chamada
    // dentro da própria view.
    'materiais/relacoes'    => ['arquivo' => 'material/relacoes',    'auth' => true,  'admin' => false],

    'clientes'              => ['arquivo' => 'cliente/index',       'auth' => true,  'admin' => false],
    'clientes/novo'         => ['arquivo' => 'cliente/create',      'auth' => true,  'admin' => true],
    'clientes/editar'       => ['arquivo' => 'cliente/edit',        'auth' => true,  'admin' => true],

    'fornecedores'          => ['arquivo' => 'fornecedor/index',    'auth' => true,  'admin' => false],
    'fornecedores/novo'     => ['arquivo' => 'fornecedor/create',   'auth' => true,  'admin' => true],
    'fornecedores/editar'   => ['arquivo' => 'fornecedor/edit',     'auth' => true,  'admin' => true],

    'estoque'               => ['arquivo' => 'estoque/index',       'auth' => true,  'admin' => false],
    'estoque/extrato'       => ['arquivo' => 'estoque/extrato',     'auth' => true,  'admin' => false],

    'compras'               => ['arquivo' => 'compra/index',        'auth' => true,  'admin' => false],
    'compras/listar'        => ['arquivo' => 'compra/listar',       'auth' => true,  'admin' => false],
    'compras/detalhe'       => ['arquivo' => 'compra/detalhe',      'auth' => true,  'admin' => false],
    'compras/comprovante'   => ['arquivo' => 'compra/comprovante',  'auth' => true,  'admin' => false],
    'compras/relatorio'     => ['arquivo' => 'compra/relatorio',    'auth' => true,  'admin' => false],

    'vendas'                => ['arquivo' => 'venda/index',         'auth' => true,  'admin' => false],
    'vendas/listar'         => ['arquivo' => 'venda/listar',        'auth' => true,  'admin' => false],
    'vendas/detalhe'        => ['arquivo' => 'venda/detalhe',       'auth' => true,  'admin' => false],
    'vendas/importar'       => ['arquivo' => 'venda/importar',      'auth' => true,  'admin' => false],
    'vendas/importacoes'    => ['arquivo' => 'venda/importacoes',   'auth' => true,  'admin' => false],
    'vendas/relatorio'      => ['arquivo' => 'venda/relatorio',     'auth' => true,  'admin' => false],

    // Financeiro: restrito a Admin, conferido em components/permissoes.php
    'financeiro/margem'         => ['arquivo' => 'financeiro/margem',         'auth' => true, 'admin' => false],
    'financeiro/margem-detalhe' => ['arquivo' => 'financeiro/margem_detalhe', 'auth' => true, 'admin' => false],
    'financeiro/contas'         => ['arquivo' => 'financeiro/contas',         'auth' => true, 'admin' => false],
    'financeiro/categorias'     => ['arquivo' => 'financeiro/categorias',     'auth' => true, 'admin' => false],
    'financeiro/relatorio'      => ['arquivo' => 'financeiro/relatorio',      'auth' => true, 'admin' => false],

    'usuarios'              => ['arquivo' => 'user/admin',          'auth' => true,  'admin' => true],
    'usuarios/novo'         => ['arquivo' => 'user/register',       'auth' => true,  'admin' => true],
    'usuarios/editar'       => ['arquivo' => 'user/edit',           'auth' => true,  'admin' => true],

    'perfil'                => ['arquivo' => 'user/perfil',         'auth' => true,  'admin' => false],

    // Parâmetros do sistema (integração da balança). Conferido de novo em
    // sistema.configurar dentro da view.
    'configuracoes'         => ['arquivo' => 'sistema/configuracoes', 'auth' => true, 'admin' => true],

    // O calendário saiu do escopo entregue. evento e as telas existem, mas
    // criar e listar evento solto não resolve problema nenhum do negócio: o
    // valor está em integrar agenda com coleta, compra, venda e vencimento de
    // conta, e isso é trabalho futuro (ver docs/roadmap-funcionalidades.md).
    // Sem rota, views/user/calendario.php fica inalcançável: ela exige
    // $router_managed e redireciona quem chega direto. Já functions/calendario/
    // continua sendo servido pelo Apache como arquivo real (o .htaccess não
    // reescreve o que existe em disco) — os dois endpoints seguem de pé atrás
    // de sessão e token CSRF, mas gravariam em evento se chamados.
];

$pagina = $_GET['pagina'] ?? 'inicio';
$pagina = trim($pagina, '/');

$config = $paginas_disponiveis[$pagina] ?? null;

// Página desconhecida (ou removida da lista) cai na inicial, igual ao padrão que você mandou
if ($config === null) {
    $pagina = 'inicio';
    $config = $paginas_disponiveis['inicio'];
}

// Exige login
if ($config['auth'] && empty($_SESSION['logado'])) {
    header('Location: '.$url_base.'/views/user/login.php');
    exit;
}

// Exige perfil Admin
if ($config['admin'] && (($_SESSION['permissao'] ?? '') !== 'Admin')) {
    header('Location: '.$url_base.'/?msgErro=' . urlencode('Acesso restrito a administradores.'));
    exit;
}

// Telas como compra, venda e cadastro de usuário processam o próprio POST
// antes de desenhar a página: o token é conferido aqui, uma vez, para todas.
require_once __DIR__ . '/components/csrf.php';
csrfExigirEmPost($url_base);

$arquivo_conteudo = __DIR__ . '/views/' . $config['arquivo'] . '.php';

// Sinaliza para sidebar.php que é o roteador quem vai fechar a página (evita fechar </html> cedo demais)
$router_managed = true;
?>
<!DOCTYPE html>
<html lang="pt-BR" data-bs-theme="auto">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($_ENV['APP_NAME'] ?? 'Reciclagem', ENT_QUOTES, 'UTF-8') ?></title>

    <!-- CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://unpkg.com/filepond/dist/filepond.min.css" rel="stylesheet" />
    <link href="https://unpkg.com/filepond-plugin-image-preview/dist/filepond-plugin-image-preview.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css">
    <?php include __DIR__ . '/components/head-fonts.php'; ?>
    <link href="<?=$url_base?>/css/theme.css" rel="stylesheet">

    <!-- JS -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <!-- Token CSRF em todo POST, sem depender de cada formulário lembrar dele:
         entra como campo escondido em todo <form method="post"> (na carga da
         página e de novo no envio, para formulários criados depois) e como
         cabeçalho X-CSRF-Token nas chamadas jQuery. O servidor recusa POST sem
         ele — ver csrfExigirEmPost() em components/csrf.php. -->
    <meta name="csrf-token" content="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <script>
        (function () {
            var token = document.querySelector('meta[name="csrf-token"]').content;

            function incluirToken(form) {
                if (!form || form.method.toLowerCase() !== 'post' || form.querySelector('input[name="csrf_token"]')) {
                    return;
                }
                var campo = document.createElement('input');
                campo.type = 'hidden';
                campo.name = 'csrf_token';
                campo.value = token;
                form.appendChild(campo);
            }

            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('form').forEach(incluirToken);
            });
            document.addEventListener('submit', function (e) { incluirToken(e.target); }, true);

            jQuery.ajaxSetup({ headers: { 'X-CSRF-Token': token } });
        })();
    </script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/i18n/pt-BR.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.mask/1.14.16/jquery.mask.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
    <!-- Idioma e ajustes comuns das tabelas. Precisa vir DEPOIS do dataTables
         e ANTES das telas, que leem $.fn.dataTable.defaults ao inicializar. -->
    <script src="<?= $url_base ?>/js/tabelas.js"></script>
    <!-- Tabelas viram cartões no celular (estilo em css/theme.css). -->
    <script src="<?= $url_base ?>/js/tabelas-celular.js"></script>
    <script src="https://unpkg.com/filepond/dist/filepond.min.js"></script>
    <script src="https://unpkg.com/filepond-plugin-file-encode/dist/filepond-plugin-file-encode.min.js"></script>
    <script src="https://unpkg.com/filepond-plugin-file-validate-type/dist/filepond-plugin-file-validate-type.min.js"></script>
    <script src="https://unpkg.com/filepond-plugin-image-exif-orientation/dist/filepond-plugin-image-exif-orientation.min.js"></script>
    <script src="https://unpkg.com/filepond-plugin-image-preview/dist/filepond-plugin-image-preview.min.js"></script>
    <script src="https://unpkg.com/filepond-plugin-image-crop/dist/filepond-plugin-image-crop.min.js"></script>
    <script src="https://unpkg.com/filepond-plugin-image-resize/dist/filepond-plugin-image-resize.min.js"></script>
    <script src="https://unpkg.com/filepond-plugin-image-transform/dist/filepond-plugin-image-transform.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/js/bootstrap.bundle.min.js" integrity="sha384-ndDqU0Gzau9qJ1lfW4pNLlhNTkCfHzAVBReH9diLvGRem5+R9g2FzA8ZGN954O5Q" crossorigin="anonymous"></script>

    <style>
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            height: 100vh;
            /* dvh desconta a barra do navegador no celular; sem isso o rodapé
               da sidebar fica atrás dela. O 100vh acima é o recuo para
               navegadores sem suporte. */
            height: 100dvh;
            /* Quem rola é a lista de itens (.sidebar-nav), não a sidebar toda:
               assim a marca em cima e o menu do usuário embaixo ficam sempre
               visíveis. Ver as regras de flex em css/theme.css. */
            overflow: hidden;
            padding: 1rem;
        }

        .content {
            margin-left: 250px;
            flex: 1;
            padding: 1rem;
        }

        html, body {
            height: 100%;
        }

        body {
            display: flex;
            flex-direction: column;
        }

        main {
            flex: 1;
        }

        select {
        color:#333
        }

        .scFormPage .select2-container .select2-dropdown {
            border-color:rgb(255, 255, 255) !important;
        }

        .select2-dropdown {
            border-radius: 0 0 10px 10px !important;
            overflow: hidden !important;
        }

        .select2-container--default .select2-search--dropdown .select2-search__field {
            border-color:rgb(255, 255, 255) ;
            border-radius: 10px !important;
        }

        .filepond--drop-label {
            color: #4c4e53;
        }

        .filepond--label-action {
            text-decoration-color: #babdc0;
        }

        .filepond--panel-root {
            background-color: #edf0f4;
        }

        .filepond--root {
        max-width: 100px;
        font-size: 12px;
        flex: auto;
        margin-left: auto;
        margin-right: auto;
        display: block;
        margin-bottom: 0%;
        }
    </style>
</head>

<body>
    <svg xmlns="http://www.w3.org/2000/svg" class="d-none"></svg>

    <main class="d-flex flex-nowrap <?= str_starts_with($pagina, 'compras') ? 'modulo-compra' : (str_starts_with($pagina, 'vendas') ? 'modulo-venda' : '') ?>">
<?php
include __DIR__ . '/components/sidebar.php';

if (is_file($arquivo_conteudo)) {
    include $arquivo_conteudo;
} else {
    include __DIR__ . '/views/inicio.php';
}

?>

        </div>

</body>
</html>
