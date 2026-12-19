<?php
namespace Opencart\Catalog\Controller\Extension\Missflorida\Startup;

/** Miss Flórida contact enhancement. GPL-3.0. */
class Contato extends \Opencart\System\Engine\Controller {
    private array $aliases = [];
    private array $languageKeywords = [];

    public function index(): void {
        if ($this->config->get('config_theme') !== 'missflorida' || !$this->config->get('theme_missflorida_status')) return;
        // Native SEO has already initialized before the extension startup actions.
        if ($this->config->get('config_seo_url')) {
            $rows = $this->db->query("SELECT `key`,`value`,`keyword` FROM `" . DB_PREFIX . "seo_url` WHERE `store_id`=" . (int)$this->config->get('config_store_id') . " AND ((`key`='route' AND `value`='information/contact') OR `key`='language')")->rows;
            foreach ($rows as $row) {
                if ($row['key'] === 'route') $this->aliases[] = $row['keyword'];
                else $this->languageKeywords[$row['keyword']] = $row['value'];
            }
        }
        $this->url->addRewrite($this);
        $this->event->register('view/*/before', new \Opencart\System\Engine\Action('extension/missflorida/startup/contato.view'), 1001);
    }

    public function rewrite(string $link): string {
        $info = parse_url(str_replace('&amp;', '&', $link));
        if (!$info) return $link;
        $query = [];
        parse_str($info['query'] ?? '', $query);
        $parts = explode('/', trim($info['path'] ?? '', '/'));
        $isContact = ($query['route'] ?? '') === 'information/contact';
        if (isset($query['route']) && !$isContact) return $link;
        if (!$isContact && !in_array(end($parts), $this->aliases, true)) return $link;
        $code = $query['language'] ?? $this->config->get('config_language');
        foreach ($parts as $part) if (isset($this->languageKeywords[$part])) $code = $this->languageKeywords[$part];
        unset($query['route'], $query['language'], $query['_route_']);
        $base = rtrim((string)$this->config->get('config_url'), '/');
        $url = $base . '/contato';
        if ($code !== 'pt-br' && preg_match('/^[a-z]{2}-[a-z]{2}$/', (string)$code)) $url .= '/' . $code;
        if ($query) $url .= '?' . http_build_query($query);
        return $url;
    }

    public function view(string &$route, array &$args, string &$code, mixed &$output): void {
        if (in_array($route, ['common/language', 'information/contact'], true)) {
            array_walk_recursive($args, static function (&$value): void {
                if (is_string($value) && preg_match('~^(?:https?://|index\\.php\\?)~i', $value)) $value = str_replace('&amp;', '&', $value);
            });
        }
        $pt = $this->config->get('config_language') === 'pt-br';
        $args['mf_contact_label'] = $pt ? 'Fale conosco' : 'Contact us';
        $args['mf_contact_url'] = html_entity_decode($this->url->link('information/contact', ['language' => $this->config->get('config_language')]), ENT_QUOTES, 'UTF-8');
        if ($route === 'common/language') {
            $code = '';
            $route = 'extension/missflorida/common/language';
        } elseif ($route === 'information/contact') {
            $phone = preg_replace('/\D/', '', (string)$this->config->get('theme_missflorida_whatsapp'));
            $args['mf_contact_whatsapp'] = preg_match('/^[0-9]{10,15}$/', $phone) ? 'https://wa.me/' . $phone : '';
            $address = trim((string)$this->config->get('config_address'));
            $args['mf_contact_address'] = in_array(strtolower($address), ['', 'address 1'], true) ? '' : $address;
            $telephone = trim((string)$this->config->get('config_telephone'));
            $args['mf_contact_telephone'] = preg_replace('/\D/', '', $telephone) === '123456789' ? '' : $telephone;
            $args['mf_contact_open'] = (string)$this->config->get('config_open');
            $args['mf_contact_comment'] = (string)$this->config->get('config_comment');
            $args['mf_contact_intro'] = $pt ? 'Conte com a Miss Flórida Professional para cuidar da beleza dos seus cabelos. Envie sua mensagem para nossa equipe.' : 'Get in touch with Miss Flórida Professional. Send a message to our team.';
            $args['mf_contact_message'] = $pt ? 'Vamos conversar' : 'Let’s talk';
            $args['mf_contact_whatsapp_label'] = $pt ? 'Conversar pelo WhatsApp' : 'Chat on WhatsApp';
            $code = '';
            $route = 'extension/missflorida/information/contact';
        }
    }
}
