<?php
namespace Opencart\Catalog\Controller\Extension\Missflorida\Startup;

class Missflorida extends \Opencart\System\Engine\Controller {
    public function index(): void {
        if ($this->config->get('config_theme') === 'missflorida' && $this->config->get('theme_missflorida_status')) {
            $this->event->register('view/*/before', new \Opencart\System\Engine\Action('extension/missflorida/startup/missflorida.event'));
            $this->event->register('controller/checkout/cart.add/before', new \Opencart\System\Engine\Action('extension/missflorida/startup/missflorida.cartBefore'));
        }
    }

    public function event(string &$route, array &$args, string &$code, mixed &$output): void {
        $views = ['common/header', 'common/footer', 'common/home', 'common/menu', 'common/search', 'common/cart', 'product/thumb', 'product/product'];
        if (!in_array($route, $views, true)) return;
        $original = $route;
        $base = rtrim((string)$this->config->get('config_url'), '/') . '/';
        $args['mf_assets'] = $base . 'extension/missflorida/catalog/view/';
        $args['mf_home'] = $this->url->link('common/home', 'language=' . $this->config->get('config_language'));
        $args['mf_shop'] = $this->url->link('extension/missflorida/product/catalogo', 'language=' . $this->config->get('config_language'));
        $phone = (string)$this->config->get('theme_missflorida_whatsapp');
        $args['mf_whatsapp'] = preg_match('/^[0-9]{10,15}$/', $phone) ? 'https://wa.me/' . $phone : '';
        $video_dir = DIR_EXTENSION . 'missflorida/catalog/view/video/';
        $args['mf_video_items'] = [];
        if ($this->config->get('theme_missflorida_video') && is_dir($video_dir)) {
            $files = [];
            foreach (new \DirectoryIterator($video_dir) as $file) {
                if ($file->isFile() && !$file->isLink() && strtolower($file->getExtension()) === 'mp4') $files[] = $file->getFilename();
            }
            $priority = ['apresentacao.mp4' => 0, 'demonstracao.mp4' => 1, 'video_cortado_final.mp4' => 2];
            usort($files, static fn($a, $b) => (($priority[$a] ?? 3) <=> ($priority[$b] ?? 3)) ?: strnatcasecmp($a, $b));
            foreach ($files as $name) {
                $title = match ($name) {
                    'apresentacao.mp4' => 'Miss Flórida Professional',
                    'demonstracao.mp4' => 'O cuidado em movimento',
                    'video_cortado_final.mp4' => 'Miss Flórida em destaque',
                    default => 'Conheça a Miss Flórida'
                };
                $poster = match ($name) {
                    'apresentacao.mp4' => 'video-one.jpg',
                    'demonstracao.mp4' => 'hero.jpg',
                    default => 'brand.jpg'
                };
                $args['mf_video_items'][] = [
                    'src' => $args['mf_assets'] . 'video/' . rawurlencode($name) . '?v=' . (int)filemtime($video_dir . $name),
                    'poster' => $args['mf_assets'] . 'image/' . $poster,
                    'title' => $title
                ];
            }
        }
        $args['mf_videos'] = count($args['mf_video_items']) > 0;
        $args['mf_modules'] = (bool)$this->config->get('theme_missflorida_modules');
        if ($original === 'common/header') {
            $public = rtrim((string)$this->config->get('theme_missflorida_public_url'), '/') . '/';
            $args['mf_og_image'] = $public . 'extension/missflorida/catalog/view/image/brand.jpg';
            $args['mf_homepage'] = ($this->request->get['route'] ?? 'common/home') === 'common/home';
            $args['mf_public_url'] = $public;
        }
        if (in_array($original, ['product/thumb', 'product/product'], true)) {
            $args['mf_consulta'] = in_array((int)($args['product_id'] ?? 0), $this->pendingIds(), true);
            $name = (string)($args['name'] ?? $args['heading_title'] ?? 'produto');
            $args['mf_consulta_url'] = $args['mf_whatsapp']
                ? $args['mf_whatsapp'] . '?text=' . rawurlencode('Olá! Gostaria de consultar preço e disponibilidade de ' . $name . '. Vi na loja Miss Flórida.')
                : $this->url->link('information/contact', 'language=' . $this->config->get('config_language'));
            $args['mf_consulta_externa'] = $args['mf_whatsapp'] !== '';
            if ($args['mf_consulta']) {
                $args['price'] = false;
                $args['special'] = false;
                $args['tax'] = false;
                $args['discounts'] = [];
                $args['stock'] = 'Preço e disponibilidade sob consulta';
            }
        }
        if ($original === 'common/home') $this->home($args);
        // OpenCart returns HTML-encoded links; Twig escapes them once at output.
        array_walk_recursive($args, static function (&$value, $key): void {
            if (is_string($value) && preg_match('~^(?:https?://|index\.php\?)~i', $value)) $value = str_replace('&amp;', '&', $value);
            elseif (is_string($value) && in_array($key, ['name','title','text','description'], true)) $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        });
        $route = 'extension/missflorida/' . $original;
    }

    private function pendingIds(): array {
        $cached = $this->config->get('mf_catalogo_pending_ids');
        if (is_array($cached)) return $cached;
        $rows = $this->db->query("SELECT product_id FROM `" . DB_PREFIX . "product` WHERE model LIKE 'MF-IG-%' AND (price <= 0 OR quantity <= 0)")->rows;
        $ids = array_map(static fn($row) => (int)$row['product_id'], $rows);
        $this->config->set('mf_catalogo_pending_ids', $ids);
        return $ids;
    }

    public function cartBefore(string &$route, array &$args): void {
        if (in_array((int)($this->request->post['product_id'] ?? 0), $this->pendingIds(), true)) {
            $route = 'extension/missflorida/startup/missflorida.consultar';
            $args = [];
        }
    }

    public function consultar(): void {
        $this->response->addHeader('Content-Type: application/json; charset=utf-8');
        $this->response->setOutput(json_encode(['error' => ['warning' => 'Consulte a Miss Flórida para confirmar preço e disponibilidade deste produto.']], JSON_UNESCAPED_UNICODE));
    }

    private function home(array &$data): void {
        $this->load->model('catalog/category');
        $this->load->model('catalog/product');
        $this->load->model('tool/image');
        $data['mf_categories'] = [];
        foreach (array_slice($this->model_catalog_category->getCategories(0), 0, 6) as $category) {
            $data['mf_categories'][] = [
                'name' => $category['name'],
                'href' => $this->url->link('product/category', 'language=' . $this->config->get('config_language') . '&path=' . $category['category_id'])
            ];
        }
        $data['mf_products'] = [];
        foreach ($this->model_catalog_product->getProducts(['sort' => 'p.date_added', 'order' => 'DESC', 'start' => 0, 'limit' => 8]) as $product) {
            $price = false;
            $special = false;
            if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
                $price = $this->currency->format($this->tax->calculate($product['price'], $product['tax_class_id'], (bool)$this->config->get('config_tax')), $this->session->data['currency']);
                if ((float)$product['special']) $special = $this->currency->format($this->tax->calculate($product['special'], $product['tax_class_id'], (bool)$this->config->get('config_tax')), $this->session->data['currency']);
            }
            $image = is_file(DIR_IMAGE . (string)$product['image']) ? $product['image'] : 'placeholder.png';
            $data['mf_products'][] = $this->load->controller('product/thumb', [
                'product_id' => $product['product_id'], 'name' => $product['name'],
                'description' => oc_substr(trim(strip_tags(html_entity_decode($product['description'], ENT_QUOTES, 'UTF-8'))), 0, 100),
                'thumb' => $this->model_tool_image->resize($image, 500, 500),
                'price' => $price, 'special' => $special, 'tax' => false,
                'minimum' => $product['minimum'], 'rating' => $product['rating'],
                'href' => $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $product['product_id'])
            ]);
        }
    }
}
