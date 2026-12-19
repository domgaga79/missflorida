<?php
namespace Opencart\Admin\Controller\Extension\MissfloridaImportador\Module;

class Catalogo extends \Opencart\System\Engine\Controller {
    private const ROUTE = 'extension/missflorida_importador/module/catalogo';

    public function index(): void {
        $this->load->language(self::ROUTE);
        $this->document->setTitle('Miss Flórida — Importar produtos');
        $this->load->model(self::ROUTE);
        $token = 'user_token=' . $this->session->data['user_token'];
        $data['preview'] = $this->link(self::ROUTE . '.preview', $token);
        $data['commit'] = $this->link(self::ROUTE . '.commit', $token);
        $data['template'] = $this->link(self::ROUTE . '.template', $token);
        $data['back'] = $this->link('marketplace/extension', $token . '&type=module');
        $data['languages'] = $this->model_extension_missflorida_importador_module_catalogo->languages();
        $data['language_id'] = (int)$this->config->get('config_language_id');
        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');
        $this->response->setOutput($this->load->view(self::ROUTE, $data));
    }

    private function authorize(): void {
        if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') throw new \RuntimeException('Use POST para importar produtos.');
        foreach ([self::ROUTE,'catalog/product','catalog/category','catalog/manufacturer'] as $route) {
            if (!$this->user->hasPermission('modify', $route)) throw new \RuntimeException('Falta permissão de modificação: ' . $route);
        }
    }

    public function preview(): void {
        $this->json(function () {
            $this->authorize();
            $file = $this->request->files['csv'] ?? [];
            if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) throw new \RuntimeException('Envie um CSV válido. Confira o limite de upload da hospedagem.');
            if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv' || (int)$file['size'] > 5*1024*1024) throw new \RuntimeException('Envie um arquivo .csv de até 5 MB.');
            $raw = file_get_contents($file['tmp_name']);
            if ($raw === false) throw new \RuntimeException('Não foi possível ler o CSV.');
            $this->load->model(self::ROUTE);
            return $this->model_extension_missflorida_importador_module_catalogo->preview($raw, (int)($this->request->post['language_id'] ?? 0), !empty($this->request->post['update']));
        });
    }

    public function commit(): void {
        $this->json(function () {
            $this->authorize();
            $this->load->model(self::ROUTE);
            return $this->model_extension_missflorida_importador_module_catalogo->batch((string)($this->request->post['job'] ?? ''));
        });
    }

    public function template(): void {
        if (!$this->user->hasPermission('access', self::ROUTE)) return;
        $this->load->model(self::ROUTE);
        $this->response->addHeader('Content-Type: text/csv; charset=utf-8');
        $this->response->addHeader('Content-Disposition: attachment; filename="produtos-missflorida.csv"');
        $this->response->addHeader('Cache-Control: no-store');
        $this->response->setOutput("\xEF\xBB\xBF" . implode(';', \Opencart\Admin\Model\Extension\MissfloridaImportador\Module\Catalogo::HEADERS) . "\r\n");
    }

    private function json(callable $action): void {
        try { $result = $action(); }
        catch (\RuntimeException $e) { $result = ['error'=>$e->getMessage()]; }
        catch (\Throwable $e) { $this->log->write('Miss Florida import: ' . $e->getMessage()); $result = ['error'=>'Falha no importador. Consulte o log de erros do OpenCart.']; }
        $this->response->addHeader('Content-Type: application/json; charset=utf-8');
        $this->response->addHeader('Cache-Control: no-store');
        $this->response->setOutput(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public function install(): void {
        if (!$this->user->hasPermission('modify', 'extension/module')) return;
        $this->load->model(self::ROUTE);
        $this->model_extension_missflorida_importador_module_catalogo->install();
    }

    public function uninstall(): void {
        if (!$this->user->hasPermission('modify', 'extension/module')) return;
        $this->load->model(self::ROUTE);
        $this->model_extension_missflorida_importador_module_catalogo->uninstall();
    }
    private function link(string $route, string $args): string {
        return $this->url->link($route, $args, true);
    }

}
