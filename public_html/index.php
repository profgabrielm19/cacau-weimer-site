<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$route = current_path();

if (str_starts_with($route, '/admin')) {
    dispatch_admin($route, $modules);
    exit;
}

dispatch_public($route, $modules);

function json_attr(array $data): string
{
    return h(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT));
}

function public_layout(string $title, string $body, string $description = ''): void
{
    $artist = setting('artist_name', 'CACAU WEIMER');
    $nav = [
        '/pinturas' => 'Pinturas',
        '/sobre' => 'Sobre',
        '/curriculo' => 'Curriculo',
        '/exposicoes' => 'Exposicoes',
        '/trabalhos-publicos' => 'Trabalhos Publicos',
        '/press' => 'Press',
        '/contato' => 'Contato',
    ];
    $slides = array_map('image_url', require dirname(__DIR__) . '/app/config/home_slides.php');
    $description = $description ?: 'Portfolio artistico de ' . $artist . '.';
    ?>
    <!doctype html>
    <html lang="pt-BR">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= h($title . ' | ' . $artist) ?></title>
        <meta name="description" content="<?= h($description) ?>">
        <link rel="canonical" href="<?= h(app_url(current_path())) ?>">
        <meta property="og:title" content="<?= h($title . ' | ' . $artist) ?>">
        <meta property="og:description" content="<?= h($description) ?>">
        <meta property="og:type" content="website">
        <meta property="og:image" content="<?= h(app_url('/assets/images/background.jpeg')) ?>">
        <link rel="stylesheet" href="/assets/css/site.css">
    </head>
    <body class="<?= current_path() === '/' ? 'is-home' : 'is-internal' ?>">
        <div class="background-stage" data-slides="<?= json_attr($slides) ?>" aria-hidden="true"></div>
        <a class="skip-link" href="#conteudo">Ir para o conteudo</a>
        <a class="artist-mark" href="/"><?= h($artist) ?></a>
        <button class="menu-toggle" type="button" aria-label="Abrir menu" aria-expanded="false" aria-controls="site-menu">
            <span></span><span></span><span></span>
        </button>
        <nav class="site-menu" id="site-menu" aria-label="Menu principal">
            <?php foreach ($nav as $href => $label): ?>
                <a href="<?= h($href) ?>"<?= current_path() === $href ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <?= $body ?>
        <script src="/assets/js/site.js" defer></script>
    </body>
    </html>
    <?php
}

function dispatch_public(string $route, array $modules): void
{
    match ($route) {
        '/', '' => public_home(),
        '/pinturas' => public_artworks($modules['artworks']),
        '/sobre' => public_page('sobre', 'Sobre', 'Texto de apresentacao da artista em construcao.'),
        '/curriculo' => public_page('curriculo', 'Curriculo', "Selecione exposicoes, formacao e projetos no painel administrativo."),
        '/exposicoes' => public_projects($modules['exhibitions']),
        '/trabalhos-publicos' => public_projects($modules['public_works']),
        '/press' => public_press($modules['press_items']),
        '/contato' => public_contact(),
        '/robots.txt' => robots_txt(),
        '/sitemap.xml' => sitemap_xml(),
        default => public_not_found(),
    };
}

function public_home(): void
{
    public_layout('Inicio', '<main id="conteudo" class="home-shell" tabindex="-1" aria-label="Slideshow de obras"></main>', 'Portfolio artistico contemporaneo.');
}

function public_artworks(array $module): void
{
    $items = public_items($module['table']);
    ob_start();
    ?>
    <main id="conteudo" class="page-shell" tabindex="-1">
        <header class="page-header">
            <h1>Pinturas</h1>
        </header>
        <?php if (!$items): ?>
            <p class="empty-state">Nenhuma obra publicada no momento.</p>
        <?php else: ?>
            <section class="art-grid" aria-label="Galeria de pinturas">
                <?php foreach ($items as $item): ?>
                    <?php $modal = [
                        'kind' => 'artwork',
                        'title' => $item['title'],
                        'subtitle' => $item['year'],
                        'image' => image_url($item['cover_image']),
                        'alt' => $item['alt_text'] ?: fallback_alt($item),
                        'meta' => array_filter([$item['technique'] ?? '', $item['dimensions'] ?? '']),
                        'description' => $item['description'] ?? '',
                    ]; ?>
                    <button class="art-tile" type="button" data-modal="<?= json_attr($modal) ?>">
                        <?php if (!empty($item['cover_image'])): ?>
                            <img src="<?= h(image_url($item['cover_image'])) ?>" alt="<?= h($item['alt_text'] ?: fallback_alt($item)) ?>" loading="lazy">
                        <?php endif; ?>
                        <span><strong><?= h($item['title']) ?></strong><em><?= h($item['year']) ?></em></span>
                    </button>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>
    <?php
    public_layout('Pinturas', ob_get_clean(), 'Galeria de pinturas de Cacau Weimer.');
}

function public_projects(array $module): void
{
    $items = public_items($module['table']);
    ob_start();
    ?>
    <main id="conteudo" class="page-shell" tabindex="-1">
        <header class="page-header">
            <h1><?= h($module['title']) ?></h1>
        </header>
        <?php if (!$items): ?>
            <p class="empty-state">Nenhum conteudo publicado no momento.</p>
        <?php else: ?>
            <section class="project-list">
                <?php foreach ($items as $item): ?>
                    <?php
                    $gallery = [];
                    if (!empty($module['gallery_table'])) {
                        foreach (gallery_items($module['gallery_table'], $module['gallery_fk'], (int) $item['id']) as $image) {
                            $gallery[] = ['image' => image_url($image['image']), 'alt' => $image['alt_text'] ?: fallback_alt($item)];
                        }
                    }
                    $title = $item['title'] ?? $item['name'];
                    $subtitle = trim(($item['date'] ?? $item['year'] ?? '') . ' ' . ($item['location'] ?? ''));
                    $modal = [
                        'kind' => 'project',
                        'title' => $title,
                        'subtitle' => $subtitle,
                        'image' => image_url($item['cover_image']),
                        'alt' => fallback_alt($item),
                        'city' => $item['city'] ?? '',
                        'description' => $item['description'] ?? '',
                        'gallery' => $gallery,
                    ];
                    ?>
                    <button class="project-row" type="button" data-modal="<?= json_attr($modal) ?>">
                        <?php if (!empty($item['cover_image'])): ?>
                            <img src="<?= h(image_url($item['cover_image'])) ?>" alt="<?= h(fallback_alt($item)) ?>" loading="lazy">
                        <?php endif; ?>
                        <span>
                            <strong><?= h($title) ?></strong>
                            <em><?= h($subtitle) ?><?= !empty($item['city']) ? ' - ' . h($item['city']) : '' ?></em>
                        </span>
                    </button>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>
    <?php
    public_layout($module['title'], ob_get_clean());
}

function public_press(array $module): void
{
    $items = public_items($module['table']);
    ob_start();
    ?>
    <main id="conteudo" class="page-shell" tabindex="-1">
        <header class="page-header"><h1>Press</h1></header>
        <?php if (!$items): ?>
            <p class="empty-state">Nenhum item de press publicado no momento.</p>
        <?php else: ?>
            <section class="press-list">
                <?php foreach ($items as $item): ?>
                    <article>
                        <?php if (!empty($item['image'])): ?>
                            <img src="<?= h(image_url($item['image'])) ?>" alt="<?= h($item['title']) ?>" loading="lazy">
                        <?php endif; ?>
                        <div>
                            <h2><?= h($item['title']) ?></h2>
                            <p class="muted"><?= h(trim(($item['vehicle'] ?? '') . ' ' . ($item['date'] ?? ''))) ?></p>
                            <?= nl2p($item['description'] ?? '') ?>
                            <?php if (!empty($item['url']) && valid_external_url($item['url'])): ?>
                                <a class="text-link" href="<?= h($item['url']) ?>" target="_blank" rel="noopener noreferrer">Abrir materia</a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>
    <?php
    public_layout('Press', ob_get_clean());
}

function public_page(string $slug, string $fallbackTitle, string $fallbackBody): void
{
    $page = page_content($slug, $fallbackTitle, $fallbackBody);
    ob_start();
    ?>
    <main id="conteudo" class="page-shell page-text" tabindex="-1">
        <header class="page-header"><h1><?= h($page['title']) ?></h1></header>
        <?php if (!empty($page['image'])): ?>
            <img class="page-portrait" src="<?= h(image_url($page['image'])) ?>" alt="<?= h($page['title']) ?>" loading="lazy">
        <?php endif; ?>
        <div class="prose"><?= nl2p($page['body']) ?></div>
    </main>
    <?php
    public_layout($page['title'], ob_get_clean());
}

function public_contact(): void
{
    $posts = public_items('instagram_posts', 6);
    $whatsapp = setting('whatsapp_number');
    ob_start();
    ?>
    <main id="conteudo" class="page-shell page-text" tabindex="-1">
        <header class="page-header"><h1>Contato</h1></header>
        <div class="contact-grid">
            <section>
                <?= nl2p(setting('contact_text')) ?>
                <?php if (setting('instagram_url') !== ''): ?>
                    <p><a class="text-link" href="<?= h(setting('instagram_url')) ?>" target="_blank" rel="noopener noreferrer">Instagram</a></p>
                <?php endif; ?>
                <?php if ($whatsapp !== ''): ?>
                    <p><a class="text-link" href="https://wa.me/<?= h(preg_replace('/\D+/', '', $whatsapp)) ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a></p>
                <?php endif; ?>
            </section>
            <form class="contact-form" data-whatsapp="<?= h(preg_replace('/\D+/', '', $whatsapp)) ?>">
                <label for="nome">Nome</label>
                <input id="nome" name="nome" required>
                <label for="assunto">Assunto</label>
                <input id="assunto" name="assunto">
                <label for="mensagem">Mensagem</label>
                <textarea id="mensagem" name="mensagem" required></textarea>
                <button type="submit">Enviar pelo WhatsApp</button>
                <p class="form-note" role="status"></p>
            </form>
        </div>
        <?php if ($posts): ?>
            <section class="instagram-strip" aria-label="Posts do Instagram">
                <?php foreach ($posts as $post): ?>
                    <?php if (valid_instagram_url($post['url'])): ?>
                        <a href="<?= h($post['url']) ?>" target="_blank" rel="noopener noreferrer">Ver post no Instagram</a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>
    <?php
    public_layout('Contato', ob_get_clean());
}

function public_not_found(): void
{
    http_response_code(404);
    public_layout('Pagina nao encontrada', '<main id="conteudo" class="page-shell"><p class="empty-state">Pagina nao encontrada.</p></main>');
}

function robots_txt(): void
{
    header('Content-Type: text/plain; charset=utf-8');
    echo "User-agent: *\nAllow: /\nSitemap: " . app_url('/sitemap.xml') . "\n";
}

function sitemap_xml(): void
{
    header('Content-Type: application/xml; charset=utf-8');
    $paths = ['/', '/pinturas', '/sobre', '/curriculo', '/exposicoes', '/trabalhos-publicos', '/press', '/contato'];
    echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
    foreach ($paths as $path) {
        echo '  <url><loc>' . h(app_url($path)) . "</loc></url>\n";
    }
    echo "</urlset>\n";
}

function admin_layout(string $title, string $body): void
{
    $items = [
        '/admin' => 'Dashboard',
        '/admin/pinturas' => 'Pinturas',
        '/admin/exposicoes' => 'Exposicoes',
        '/admin/trabalhos-publicos' => 'Trabalhos publicos',
        '/admin/press' => 'Press',
        '/admin/instagram' => 'Instagram',
        '/admin/sobre' => 'Sobre',
        '/admin/curriculo' => 'Curriculo',
        '/admin/configuracoes' => 'Configuracoes',
        '/admin/conta' => 'Conta',
    ];
    ?>
    <!doctype html>
    <html lang="pt-BR">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= h($title) ?> | Admin</title>
        <link rel="stylesheet" href="/assets/css/admin.css">
    </head>
    <body>
        <aside class="admin-sidebar">
            <a class="admin-brand" href="/admin"><?= h(setting('artist_name', 'CACAU WEIMER')) ?></a>
            <nav>
                <?php foreach ($items as $href => $label): ?>
                    <a href="<?= h($href) ?>"<?= current_path() === $href ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
                <?php endforeach; ?>
            </nav>
            <form method="post" action="/admin/logout"><?= csrf_field() ?><button type="submit">Sair</button></form>
        </aside>
        <main class="admin-main">
            <?php foreach (take_flash() as $message): ?>
                <p class="flash <?= h($message['type']) ?>"><?= h($message['message']) ?></p>
            <?php endforeach; ?>
            <?= $body ?>
        </main>
        <script src="/assets/js/admin.js" defer></script>
    </body>
    </html>
    <?php
}

function dispatch_admin(string $route, array $modules): void
{
    if ($route === '/admin/setup') {
        admin_setup();
        return;
    }
    if ($route === '/admin/login') {
        admin_login();
        return;
    }
    if ($route === '/admin/logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        session_unset();
        session_destroy();
        redirect_to('/admin/login');
    }

    require_admin();

    if ($route === '/admin') {
        admin_dashboard();
        return;
    }
    if ($route === '/admin/sobre' || $route === '/admin/curriculo') {
        admin_page_editor(trim(str_replace('/admin/', '', $route), '/'));
        return;
    }
    if ($route === '/admin/configuracoes') {
        admin_settings();
        return;
    }
    if ($route === '/admin/conta') {
        admin_account();
        return;
    }

    foreach ($modules as $key => $module) {
        $base = '/admin/' . $module['route'];
        if ($route === $base) {
            admin_module_list($key, $module);
            return;
        }
        if ($route === $base . '/criar') {
            admin_module_form($key, $module);
            return;
        }
        if ($route === $base . '/editar') {
            admin_module_form($key, $module, (int) ($_GET['id'] ?? 0));
            return;
        }
        if ($route === $base . '/excluir' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            admin_module_delete($module, (int) ($_POST['id'] ?? 0));
            redirect_to($base);
        }
    }

    http_response_code(404);
    admin_layout('Nao encontrado', '<h1>Pagina nao encontrada</h1>');
}

function admin_setup(): void
{
    if (!db()) {
        echo '<p>Configure o banco no .env e importe database/database.sql antes do setup.</p>';
        return;
    }
    if (admin_exists()) {
        redirect_to('/admin/login');
    }
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $key = (string) ($_POST['install_key'] ?? '');
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if (!hash_equals(env_value('INSTALL_KEY'), $key)) {
            $error = 'Chave de instalacao invalida.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            $error = 'Informe um e-mail valido e senha com pelo menos 8 caracteres.';
        } else {
            execute_query('INSERT INTO admins (email, password_hash, created_at, updated_at) VALUES (:email, :hash, NOW(), NOW())', [
                'email' => $email,
                'hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            flash('success', 'Administradora criada. Faca login para continuar.');
            redirect_to('/admin/login');
        }
    }
    auth_screen('Criar primeira administradora', $error, true);
}

function admin_login(): void
{
    if (is_admin()) {
        redirect_to('/admin');
    }
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        if (login_blocked()) {
            $error = 'Muitas tentativas. Aguarde alguns minutos e tente novamente.';
        } else {
            $admin = fetch_one('SELECT * FROM admins WHERE email = :email LIMIT 1', ['email' => trim((string) ($_POST['email'] ?? ''))]);
            if ($admin && password_verify((string) ($_POST['password'] ?? ''), $admin['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int) $admin['id'];
                clear_login_failures();
                redirect_to('/admin');
            }
            record_login_failure();
            $error = 'E-mail ou senha invalidos.';
        }
    }
    auth_screen('Entrar no painel', $error, false);
}

function auth_screen(string $title, string $error, bool $setup): void
{
    ?>
    <!doctype html>
    <html lang="pt-BR">
    <head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= h($title) ?></title><link rel="stylesheet" href="/assets/css/admin.css"></head>
    <body class="auth-body">
        <form class="auth-card" method="post">
            <h1><?= h($title) ?></h1>
            <?php foreach (take_flash() as $message): ?><p class="flash <?= h($message['type']) ?>"><?= h($message['message']) ?></p><?php endforeach; ?>
            <?php if ($error): ?><p class="flash error"><?= h($error) ?></p><?php endif; ?>
            <?= csrf_field() ?>
            <?php if ($setup): ?><label>Chave de instalacao<input name="install_key" required></label><?php endif; ?>
            <label>E-mail<input type="email" name="email" required></label>
            <label>Senha<input type="password" name="password" required></label>
            <button type="submit"><?= $setup ? 'Criar administradora' : 'Entrar' ?></button>
        </form>
    </body>
    </html>
    <?php
}

function admin_dashboard(): void
{
    $counts = [
        'Pinturas' => fetch_one('SELECT COUNT(*) AS total FROM artworks')['total'] ?? 0,
        'Exposicoes' => fetch_one('SELECT COUNT(*) AS total FROM exhibitions')['total'] ?? 0,
        'Trabalhos publicos' => fetch_one('SELECT COUNT(*) AS total FROM public_works')['total'] ?? 0,
        'Press' => fetch_one('SELECT COUNT(*) AS total FROM press_items')['total'] ?? 0,
    ];
    ob_start();
    ?>
    <h1>Dashboard</h1>
    <section class="stats">
        <?php foreach ($counts as $label => $total): ?>
            <article><strong><?= h((string) $total) ?></strong><span><?= h($label) ?></span></article>
        <?php endforeach; ?>
    </section>
    <?php
    admin_layout('Dashboard', ob_get_clean());
}

function admin_module_list(string $key, array $module): void
{
    $titleColumn = isset($module['fields']['name']) ? 'name' : (isset($module['fields']['url']) ? 'url' : 'title');
    $rows = fetch_all("SELECT * FROM {$module['table']} ORDER BY sort_order ASC, created_at DESC");
    ob_start();
    ?>
    <header class="admin-header">
        <h1><?= h($module['title']) ?></h1>
        <a class="button" href="/admin/<?= h($module['route']) ?>/criar">Cadastrar</a>
    </header>
    <table>
        <thead><tr><th>Titulo</th><th>Publicado</th><th>Ordem</th><th>Acoes</th></tr></thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?= h((string) ($row[$titleColumn] ?? '')) ?></td>
                    <td><?= ((int) ($row['published'] ?? 0)) === 1 ? 'Sim' : 'Nao' ?></td>
                    <td><?= h((string) ($row['sort_order'] ?? 0)) ?></td>
                    <td class="actions">
                        <a href="/admin/<?= h($module['route']) ?>/editar?id=<?= h((string) $row['id']) ?>">Editar</a>
                        <form method="post" action="/admin/<?= h($module['route']) ?>/excluir" data-confirm="Excluir definitivamente?">
                            <?= csrf_field() ?><input type="hidden" name="id" value="<?= h((string) $row['id']) ?>"><button type="submit">Excluir</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (!$rows): ?><p class="empty-admin">Nenhum registro cadastrado.</p><?php endif; ?>
    <?php
    admin_layout($module['title'], ob_get_clean());
}

function admin_module_form(string $key, array $module, int $id = 0): void
{
    $item = $id ? fetch_one("SELECT * FROM {$module['table']} WHERE id = :id", ['id' => $id]) : [];
    if ($id && !$item) {
        flash('error', 'Registro nao encontrado.');
        redirect_to('/admin/' . $module['route']);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $data = [];
        foreach ($module['fields'] as $field => $meta) {
            if ($meta['type'] === 'checkbox') {
                $data[$field] = isset($_POST[$field]) ? 1 : 0;
                continue;
            }
            $value = trim((string) ($_POST[$field] ?? ''));
            if (!empty($meta['required']) && $value === '') {
                flash('error', 'Preencha o campo ' . $meta['label'] . '.');
                redirect_to($_SERVER['REQUEST_URI']);
            }
            if ($meta['type'] === 'url' && $value !== '') {
                $ok = $key === 'instagram_posts' ? valid_instagram_url($value) : valid_external_url($value);
                if (!$ok) {
                    flash('error', 'Informe uma URL valida.');
                    redirect_to($_SERVER['REQUEST_URI']);
                }
            }
            $data[$field] = $value;
        }

        if (!isset($data['sort_order'])) {
            $data['sort_order'] = 0;
        }
        if (!isset($data['published'])) {
            $data['published'] = 0;
        }

        $uploaded = !empty($module['image_field']) ? upload_image($_FILES['cover_image'] ?? []) : null;
        $existingImage = !empty($module['image_field']) && !empty($item[$module['image_field']]) ? $item[$module['image_field']] : '';
        if (!empty($module['image_field']) && (int) $data['published'] === 1 && !$uploaded && !$existingImage) {
            flash('error', 'Cadastre uma imagem antes de publicar.');
            redirect_to($_SERVER['REQUEST_URI']);
        }
        if ($uploaded) {
            if (!empty($item[$module['image_field']])) {
                delete_public_file($item[$module['image_field']]);
            }
            $data[$module['image_field']] = $uploaded;
        } elseif (!empty($module['image_field']) && $id) {
            $data[$module['image_field']] = $item[$module['image_field']];
        }

        if ($id) {
            $sets = [];
            foreach (array_keys($data) as $field) {
                $sets[] = "{$field} = :{$field}";
            }
            $data['id'] = $id;
            execute_query("UPDATE {$module['table']} SET " . implode(', ', $sets) . ', updated_at = NOW() WHERE id = :id', $data);
            save_gallery_uploads($module, $id);
            remove_gallery_images($module);
            flash('success', 'Registro atualizado.');
        } else {
            $fields = array_keys($data);
            execute_query(
                "INSERT INTO {$module['table']} (" . implode(', ', $fields) . ', created_at, updated_at) VALUES (:' . implode(', :', $fields) . ', NOW(), NOW())',
                $data
            );
            $newId = (int) db()->lastInsertId();
            save_gallery_uploads($module, $newId);
            flash('success', 'Registro cadastrado.');
        }
        redirect_to('/admin/' . $module['route']);
    }

    $gallery = (!empty($module['gallery_table']) && $id) ? gallery_items($module['gallery_table'], $module['gallery_fk'], $id) : [];
    ob_start();
    ?>
    <h1><?= $id ? 'Editar ' : 'Cadastrar ' ?><?= h($module['singular']) ?></h1>
    <form class="admin-form" method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <?php foreach ($module['fields'] as $field => $meta): ?>
            <?= render_field($field, $meta, $item ?: []) ?>
        <?php endforeach; ?>
        <?php if (!empty($module['image_field'])): ?>
            <label>Imagem de capa<input type="file" name="cover_image" accept="image/jpeg,image/png,image/webp"></label>
            <?php if (!empty($item[$module['image_field']])): ?><img class="admin-thumb" src="<?= h(image_url($item[$module['image_field']])) ?>" alt=""><?php endif; ?>
        <?php endif; ?>
        <?php if (!empty($module['gallery_table'])): ?>
            <label>Imagens adicionais<input type="file" name="gallery_images[]" accept="image/jpeg,image/png,image/webp" multiple></label>
            <?php if ($gallery): ?>
                <div class="gallery-admin">
                    <?php foreach ($gallery as $image): ?>
                        <label><img src="<?= h(image_url($image['image'])) ?>" alt=""><span><input type="checkbox" name="delete_gallery[]" value="<?= h((string) $image['id']) ?>"> remover</span></label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        <div class="form-actions">
            <button type="submit">Salvar</button>
            <a href="/admin/<?= h($module['route']) ?>">Cancelar</a>
        </div>
    </form>
    <?php
    admin_layout($module['title'], ob_get_clean());
}

function save_gallery_uploads(array $module, int $itemId): void
{
    if (empty($module['gallery_table']) || empty($_FILES['gallery_images'])) {
        return;
    }
    $files = $_FILES['gallery_images'];
    foreach ($files['name'] as $index => $name) {
        $file = [
            'name' => $name,
            'type' => $files['type'][$index],
            'tmp_name' => $files['tmp_name'][$index],
            'error' => $files['error'][$index],
            'size' => $files['size'][$index],
        ];
        $path = upload_image($file);
        if ($path) {
            execute_query(
                "INSERT INTO {$module['gallery_table']} ({$module['gallery_fk']}, image, alt_text, sort_order, created_at) VALUES (:id, :image, '', 0, NOW())",
                ['id' => $itemId, 'image' => $path]
            );
        }
    }
}

function remove_gallery_images(array $module): void
{
    if (empty($module['gallery_table']) || empty($_POST['delete_gallery']) || !is_array($_POST['delete_gallery'])) {
        return;
    }
    foreach ($_POST['delete_gallery'] as $id) {
        $image = fetch_one("SELECT * FROM {$module['gallery_table']} WHERE id = :id", ['id' => (int) $id]);
        if ($image) {
            delete_public_file($image['image']);
            execute_query("DELETE FROM {$module['gallery_table']} WHERE id = :id", ['id' => (int) $id]);
        }
    }
}

function admin_module_delete(array $module, int $id): void
{
    verify_csrf();
    $item = fetch_one("SELECT * FROM {$module['table']} WHERE id = :id", ['id' => $id]);
    if (!$item) {
        flash('error', 'Registro nao encontrado.');
        return;
    }
    if (!empty($module['image_field'])) {
        delete_public_file($item[$module['image_field']] ?? null);
    }
    if (!empty($module['gallery_table'])) {
        foreach (gallery_items($module['gallery_table'], $module['gallery_fk'], $id) as $image) {
            delete_public_file($image['image']);
        }
    }
    execute_query("DELETE FROM {$module['table']} WHERE id = :id", ['id' => $id]);
    flash('success', 'Registro excluido.');
}

function admin_page_editor(string $slug): void
{
    $labels = ['sobre' => 'Sobre', 'curriculo' => 'Curriculo'];
    $page = page_content($slug, $labels[$slug], '');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $image = upload_image($_FILES['image'] ?? []) ?: ($page['image'] ?? null);
        execute_query(
            'INSERT INTO pages (slug, title, body, image, updated_at) VALUES (:slug, :title, :body, :image, NOW())
             ON DUPLICATE KEY UPDATE title = VALUES(title), body = VALUES(body), image = VALUES(image), updated_at = NOW()',
            ['slug' => $slug, 'title' => trim((string) $_POST['title']), 'body' => trim((string) $_POST['body']), 'image' => $image]
        );
        flash('success', 'Pagina atualizada.');
        redirect_to('/admin/' . $slug);
    }
    ob_start();
    ?>
    <h1><?= h($labels[$slug]) ?></h1>
    <form class="admin-form" method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <label>Titulo<input name="title" value="<?= h($page['title']) ?>" required></label>
        <label>Texto<textarea name="body" required><?= h($page['body']) ?></textarea></label>
        <label>Fotografia opcional<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
        <?php if (!empty($page['image'])): ?><img class="admin-thumb" src="<?= h(image_url($page['image'])) ?>" alt=""><?php endif; ?>
        <button type="submit">Salvar</button>
    </form>
    <?php
    admin_layout($labels[$slug], ob_get_clean());
}

function admin_settings(): void
{
    $fields = [
        'artist_name' => 'Nome da artista',
        'whatsapp_number' => 'WhatsApp',
        'instagram_url' => 'URL do Instagram',
        'contact_text' => 'Texto de contato',
    ];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        foreach ($fields as $key => $label) {
            $value = trim((string) ($_POST[$key] ?? ''));
            if ($key === 'instagram_url' && $value !== '' && !valid_instagram_url($value)) {
                flash('error', 'URL do Instagram invalida.');
                redirect_to('/admin/configuracoes');
            }
            save_setting($key, $value);
        }
        flash('success', 'Configuracoes atualizadas.');
        redirect_to('/admin/configuracoes');
    }
    ob_start();
    ?>
    <h1>Configuracoes</h1>
    <form class="admin-form" method="post">
        <?= csrf_field() ?>
        <?php foreach ($fields as $key => $label): ?>
            <label><?= h($label) ?>
                <?php if ($key === 'contact_text'): ?>
                    <textarea name="<?= h($key) ?>"><?= h(setting($key)) ?></textarea>
                <?php else: ?>
                    <input name="<?= h($key) ?>" value="<?= h(setting($key)) ?>">
                <?php endif; ?>
            </label>
        <?php endforeach; ?>
        <button type="submit">Salvar</button>
    </form>
    <?php
    admin_layout('Configuracoes', ob_get_clean());
}

function admin_account(): void
{
    $admin = fetch_one('SELECT * FROM admins WHERE id = :id', ['id' => (int) $_SESSION['admin_id']]);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $email = trim((string) ($_POST['email'] ?? ''));
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        if (!$admin || !password_verify($current, $admin['password_hash'])) {
            flash('error', 'Senha atual invalida.');
            redirect_to('/admin/conta');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'E-mail invalido.');
            redirect_to('/admin/conta');
        }
        $params = ['email' => $email, 'id' => (int) $admin['id']];
        $sql = 'UPDATE admins SET email = :email, updated_at = NOW()';
        if ($new !== '') {
            if (strlen($new) < 8) {
                flash('error', 'A nova senha precisa ter pelo menos 8 caracteres.');
                redirect_to('/admin/conta');
            }
            $sql .= ', password_hash = :hash';
            $params['hash'] = password_hash($new, PASSWORD_DEFAULT);
        }
        execute_query($sql . ' WHERE id = :id', $params);
        flash('success', 'Conta atualizada.');
        redirect_to('/admin/conta');
    }
    ob_start();
    ?>
    <h1>Conta</h1>
    <form class="admin-form" method="post">
        <?= csrf_field() ?>
        <label>E-mail<input type="email" name="email" value="<?= h($admin['email'] ?? '') ?>" required></label>
        <label>Senha atual<input type="password" name="current_password" required></label>
        <label>Nova senha<input type="password" name="new_password" minlength="8"></label>
        <button type="submit">Atualizar conta</button>
    </form>
    <?php
    admin_layout('Conta', ob_get_clean());
}
