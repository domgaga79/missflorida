<?php
namespace Opencart\Admin\Controller\Extension\Missflorida\Theme;

class Missflorida extends \Opencart\System\Engine\Controller {
    private const ROUTE = 'extension/missflorida/theme/missflorida';

    public function index(): void {
        $this->load->language(self::ROUTE);
        $this->document->setTitle('Miss Flórida Professional');
        $store_id = (int)($this->request->get['store_id'] ?? 0);
        $this->load->model('setting/setting');
        $settings = $this->model_setting_setting->getSetting('theme_missflorida', $store_id);
        $data = $settings + [
            'theme_missflorida_status' => 1,
            'theme_missflorida_public_url' => 'https://missflorida.bacuridigital.com/',
            'theme_missflorida_whatsapp' => '',
            'theme_missflorida_video' => 1,
            'theme_missflorida_modules' => 0
        ];
        $token = 'user_token=' . $this->session->data['user_token'];
        $data['save'] = $this->link(self::ROUTE . '.save', $token . '&store_id=' . $store_id);
        $data['back'] = $this->link('marketplace/extension', $token . '&type=theme');
        $data['breadcrumbs'] = [
            ['text' => 'Painel', 'href' => $this->link('common/dashboard', $token)],
            ['text' => 'Temas', 'href' => $data['back']],
            ['text' => 'Miss Flórida', 'href' => $this->link(self::ROUTE, $token . '&store_id=' . $store_id)]
        ];
        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');
        $this->response->setOutput($this->load->view(self::ROUTE, $data));
    }

    public function save(): void {
        $json = [];
        $store_id = (int)($this->request->get['store_id'] ?? 0);
        if (!$this->user->hasPermission('modify', self::ROUTE) || !$this->user->hasPermission('modify', 'setting/setting')) {
            $json['error'] = 'Você não tem permissão para modificar o tema e as configurações da loja.';
        }
        $url = rtrim(trim((string)($this->request->post['theme_missflorida_public_url'] ?? '')), '/') . '/';
        $parts = parse_url($url);
        if (!filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https' || !empty($parts['user']) || !empty($parts['pass']) || !empty($parts['query']) || !empty($parts['fragment'])) {
            $json['error'] = 'Informe a URL pública HTTPS da loja, sem parâmetros.';
        }
        $phone = trim((string)($this->request->post['theme_missflorida_whatsapp'] ?? ''));
        if ($phone !== '' && !preg_match('/^[0-9]{10,15}$/', $phone)) {
            $json['error'] = 'WhatsApp: use apenas números com código do país e DDD. Exemplo de formato: 5575999999999.';
        }
        if (!$json) {
            $this->load->model('setting/setting');
            $status = !empty($this->request->post['theme_missflorida_status']);
            if ($status) $this->registerStartup();
            $this->model_setting_setting->editSetting('theme_missflorida', [
                'theme_missflorida_status' => (int)$status,
                'theme_missflorida_public_url' => $url,
                'theme_missflorida_whatsapp' => $phone,
                'theme_missflorida_video' => (int)!empty($this->request->post['theme_missflorida_video']),
                'theme_missflorida_modules' => (int)!empty($this->request->post['theme_missflorida_modules'])
            ], $store_id);
            // Keep the remaining config values. editSetting('config', ...) would erase them.
            $settings = $this->model_setting_setting->getSetting('config', $store_id);
            if ($status || ($settings['config_theme'] ?? '') === 'missflorida') {
                $theme = $status ? 'missflorida' : 'basic';
                if (array_key_exists('config_theme', $settings)) {
                    $this->model_setting_setting->editValue('config', 'config_theme', $theme, $store_id);
                } else {
                    $this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id`='" . $store_id . "', `code`='config', `key`='config_theme', `value`='" . $theme . "', `serialized`='0'");
                }
            }
            $this->cache->delete('template');
            $json['success'] = $status ? 'Tema ativado para esta loja.' : 'Tema desativado. O tema básico foi restaurado.';
        }
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    public function install(): void {
        if (!$this->user->hasPermission('modify', 'extension/theme')) return;
        $this->registerStartup();
    }

    private function registerStartup(): void {
        $this->load->model('setting/startup');
        $this->model_setting_startup->deleteStartupByCode('missflorida');
        $this->model_setting_startup->addStartup([
            'code' => 'missflorida', 'description' => 'Miss Flórida Professional',
            'action' => 'catalog/extension/missflorida/startup/missflorida', 'status' => 1, 'sort_order' => 2
        ]);
    }

    public function uninstall(): void {
        if (!$this->user->hasPermission('modify', 'extension/theme')) return;
        $this->load->model('setting/startup');
        $this->model_setting_startup->deleteStartupByCode('missflorida');
        $this->load->model('setting/setting');
        $stores = $this->db->query("SELECT DISTINCT store_id FROM `" . DB_PREFIX . "setting` WHERE `key` = 'config_theme' AND `value` = 'missflorida'")->rows;
        foreach ($stores as $store) {
            $this->model_setting_setting->editValue('config', 'config_theme', 'basic', (int)$store['store_id']);
        }
    }
    private function link(string $route, string $args): string {
        return $this->url->link($route, $args, true);
    }

}
