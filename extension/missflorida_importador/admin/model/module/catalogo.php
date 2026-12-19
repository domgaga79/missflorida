<?php
namespace Opencart\Admin\Model\Extension\MissfloridaImportador\Module;

/** Standalone products, OpenCart 4.1 product_code schema, default store (0). */
class Catalogo extends \Opencart\System\Engine\Model {
    public const HEADERS = ['sku','nome','descricao','preco','estoque','categorias','marca','imagem','imagens_adicionais','peso_kg','comprimento_cm','largura_cm','altura_cm','ativo','seo'];

    public function install(): void {
        $this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "missflorida_import_job` (
            `token` varchar(64) NOT NULL, `user_id` int NOT NULL, `payload` mediumtext NOT NULL,
            `cursor` int NOT NULL DEFAULT 0, `created_count` int NOT NULL DEFAULT 0,
            `updated_count` int NOT NULL DEFAULT 0, `failed_count` int NOT NULL DEFAULT 0,
            `report` mediumtext NOT NULL, `expires_at` datetime NOT NULL,
            PRIMARY KEY (`token`), KEY (`expires_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function uninstall(): void {
        $this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "missflorida_import_job`");
    }

    public function preview(string $raw, int $language_id, bool $update): array {
        if (strncmp(VERSION, '4.1.', 4) !== 0) throw new \RuntimeException('Este importador exige OpenCart 4.1. Foi validado no 4.1.0.4.');
        if (!isset($this->languages()[$language_id])) throw new \RuntimeException('Selecione um idioma ativo da loja.');
        $this->checkEngines();
        if (strlen($raw) > 5 * 1024 * 1024) throw new \RuntimeException('O arquivo deve ter até 5 MB.');
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (!mb_check_encoding($raw, 'UTF-8')) throw new \RuntimeException('Salve o CSV com codificação UTF-8.');
        if (str_contains($raw, "\0")) throw new \RuntimeException('O arquivo contém dados binários. Envie um CSV de texto.');
        $first = strtok($raw, "\r\n");
        $delimiter = ';'; $best = 0;
        foreach ([';', ',', "\t"] as $candidate) {
            $count = count(str_getcsv((string)$first, $candidate, '"', ''));
            if ($count > $best) { $best = $count; $delimiter = $candidate; }
        }
        $fp = fopen('php://temp', 'w+'); fwrite($fp, $raw); rewind($fp);
        try {
            $headers = fgetcsv($fp, 0, $delimiter, '"', '');
            if (!$headers) throw new \RuntimeException('O CSV está vazio.');
            $headers = array_map(static fn($v) => mb_strtolower(trim((string)$v), 'UTF-8'), $headers);
            if (count($headers) !== count(array_unique($headers))) throw new \RuntimeException('Há cabeçalhos repetidos.');
            $unknown = array_diff($headers, self::HEADERS);
            if ($unknown) throw new \RuntimeException('Colunas desconhecidas: ' . implode(', ', $unknown));
            foreach (['sku','nome','preco','estoque'] as $required) {
                if (!in_array($required, $headers, true)) throw new \RuntimeException('Falta a coluna obrigatória: ' . $required);
            }
            $rows = []; $errors = []; $seen = []; $slugs = []; $record = 1;
            while (($cells = fgetcsv($fp, 0, $delimiter, '"', '')) !== false) {
                $record++;
                if (count(array_filter($cells, static fn($v) => trim((string)$v) !== '')) === 0) continue;
                if (count($rows) + count($errors) >= 1000) throw new \RuntimeException('Limite de 1.000 produtos por arquivo. Divida o catálogo em arquivos menores.');
                $r = [];
                try {
                    if (count($cells) !== count($headers)) throw new \RuntimeException('Número de campos diferente do cabeçalho. Confira as aspas do CSV.');
                    $r = array_map(static fn($v) => trim((string)$v), array_combine($headers, $cells));
                    $r = $this->normalize($r);
                    $key = mb_strtolower($r['sku'], 'UTF-8');
                    if (isset($seen[$key])) throw new \RuntimeException('SKU repetido no arquivo.');
                    $seen[$key] = true;
                    $id = $this->findProduct($r['sku']);
                    if ($id && !$update) throw new \RuntimeException('SKU já cadastrado. Ative a atualização por SKU para atualizar este produto.');
                    $this->checkExisting($id);
                    $this->checkSeo($r['seo'], $id, $language_id);
                    if ($r['seo'] !== '') {
                        if (isset($slugs[$r['seo']])) throw new \RuntimeException('URL SEO repetida no arquivo.');
                        $slugs[$r['seo']] = true;
                    }
                    $r['_id'] = $id; $r['_record'] = $record;
                    $r['_weight_class_id'] = $r['peso_kg'] !== '' ? $this->unit('weight', 'kg', $language_id) : (int)$this->config->get('config_weight_class_id');
                    $r['_length_class_id'] = ($r['comprimento_cm'] !== '' || $r['largura_cm'] !== '' || $r['altura_cm'] !== '') ? $this->unit('length', 'cm', $language_id) : (int)$this->config->get('config_length_class_id');
                    $this->checkDimensions($r, $id);
                    $rows[] = $r;
                } catch (\RuntimeException $e) { $errors[] = ['linha'=>$record, 'sku'=>$r['sku'] ?? '', 'erro'=>$e->getMessage()]; }
            }
        } finally { fclose($fp); }
        if (!$rows && !$errors) throw new \RuntimeException('Preencha os produtos abaixo do cabeçalho. O modelo entregue não contém produtos reais.');
        $result = ['total'=>count($rows)+count($errors), 'errors'=>$errors, 'rows'=>[], 'token'=>''];
        foreach (array_slice($rows, 0, 50) as $r) $result['rows'][] = ['linha'=>$r['_record'], 'sku'=>$r['sku'], 'nome'=>$r['nome'], 'preco'=>$r['preco'], 'estoque'=>$r['estoque'], 'acao'=>$r['_id'] ? 'Atualizar' : 'Criar', 'ativo'=>$r['ativo'] === '' ? ($r['_id'] ? 'Preservar' : 'Não') : ($r['ativo'] ? 'Sim' : 'Não')];
        if (!$errors) {
            $token = bin2hex(random_bytes(32));
            $payload = json_encode(['rows'=>$rows, 'language_id'=>$language_id, 'update'=>$update], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $this->db->query("DELETE FROM `" . DB_PREFIX . "missflorida_import_job` WHERE expires_at < NOW()");
            $this->db->query("INSERT INTO `" . DB_PREFIX . "missflorida_import_job` SET token='" . $token . "', user_id='" . (int)$this->user->getId() . "', payload='" . $this->db->escape($payload) . "', report='[]', expires_at=DATE_ADD(NOW(), INTERVAL 30 MINUTE)");
            $result['token'] = $token;
        }
        return $result;
    }

    /** Each transaction commits one product and its cursor together; retrying a batch is safe. */
    public function batch(string $token): array {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) throw new \RuntimeException('Prévia inválida.');
        $lock = 'mf_import_' . substr(hash('sha256', DB_PREFIX . (defined('DB_DATABASE') ? DB_DATABASE : 'opencart')), 0, 40);
        $locked = $this->db->query("SELECT GET_LOCK('" . $lock . "', 0) AS acquired")->row;
        if (empty($locked['acquired'])) return ['busy'=>true];
        try {
            $job = $this->db->query("SELECT * FROM `" . DB_PREFIX . "missflorida_import_job` WHERE token='" . $token . "' AND user_id='" . (int)$this->user->getId() . "' AND expires_at >= NOW()")->row;
            if (!$job) throw new \RuntimeException('A prévia expirou ou pertence a outro usuário. Envie o CSV novamente.');
            $payload = json_decode($job['payload'], true, 512, JSON_THROW_ON_ERROR);
            $rows = $payload['rows']; $report = json_decode($job['report'], true, 512, JSON_THROW_ON_ERROR);
            $cursor = (int)$job['cursor']; $end = min($cursor + 20, count($rows));
            $this->checkEngines();
            $this->load->model('catalog/product'); $this->load->model('catalog/category');
            $this->load->model('catalog/manufacturer'); $this->load->model('design/seo_url');
            while ($cursor < $end) {
                $r = $rows[$cursor]; $field = '';
                $this->db->query('START TRANSACTION');
                try {
                    $id = $this->findProduct($r['sku']);
                    if ($id !== (int)$r['_id']) throw new \RuntimeException('O cadastro deste SKU mudou após a prévia. Envie o arquivo novamente.');
                    $this->checkExisting($id);
                    $this->checkDimensions($r, $id);
                    $this->checkSeo($r['seo'], $id, (int)$payload['language_id']);
                    foreach (array_filter(array_merge([$r['imagem']], $r['imagens_adicionais'] !== '' ? explode('|', $r['imagens_adicionais']) : [])) as $image) $this->image($image);
                    $this->writeProduct($r, $id, (int)$payload['language_id']);
                    $field = $id ? 'updated_count' : 'created_count';
                    $this->progress($token, $cursor+1, $field, $report);
                    $this->db->query('COMMIT');
                } catch (\Throwable $e) {
                    $this->db->query('ROLLBACK');
                    $this->log->write('Miss Florida import SKU ' . $r['sku'] . ': ' . $e->getMessage());
                    $report[] = ['linha'=>$r['_record'], 'sku'=>$r['sku'], 'erro'=>$e instanceof \RuntimeException ? $e->getMessage() : 'Falha ao gravar. Consulte o log de erros do OpenCart.'];
                    $this->progress($token, $cursor+1, 'failed_count', $report);
                }
                $cursor++;
            }
            $this->cache->delete('product'); $this->cache->delete('category'); $this->cache->delete('manufacturer');
            $job = $this->db->query("SELECT * FROM `" . DB_PREFIX . "missflorida_import_job` WHERE token='" . $token . "'")->row;
            return ['done'=>(int)$job['cursor'] >= count($rows), 'cursor'=>(int)$job['cursor'], 'total'=>count($rows), 'created'=>(int)$job['created_count'], 'updated'=>(int)$job['updated_count'], 'failed'=>(int)$job['failed_count'], 'errors'=>$report];
        } finally { $this->db->query("SELECT RELEASE_LOCK('" . $lock . "')"); }
    }

    private function progress(string $token, int $cursor, string $field, array $report): void {
        if (!in_array($field, ['created_count','updated_count','failed_count'], true)) throw new \LogicException('Invalid counter');
        $this->db->query("UPDATE `" . DB_PREFIX . "missflorida_import_job` SET `cursor`='" . $cursor . "', `" . $field . "`=`" . $field . "`+1, report='" . $this->db->escape(json_encode($report, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) . "' WHERE token='" . $token . "'");
    }

    public function languages(): array {
        $out = [];
        foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "language` WHERE status=1 ORDER BY name")->rows as $r) $out[(int)$r['language_id']] = $r;
        return $out;
    }

    private function normalize(array $r): array {
        $r += array_fill_keys(self::HEADERS, '');
        foreach (['sku'=>64,'nome'=>255,'marca'=>64,'descricao'=>10000] as $key=>$max) {
            if (mb_strlen($r[$key], 'UTF-8') > $max || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $r[$key])) throw new \RuntimeException('Campo inválido ou muito longo: ' . $key);
        }
        if ($r['sku'] === '' || $r['nome'] === '') throw new \RuntimeException('SKU e nome são obrigatórios.');
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $r['sku'])) throw new \RuntimeException('SKU: use letras sem acento, números, ponto, hífen ou sublinhado.');
        $r['preco'] = $this->number($r['preco'], 2, 9999999.99);
        if (!preg_match('/^\d{1,9}$/', $r['estoque']) || (int)$r['estoque'] > 2147483647) throw new \RuntimeException('Estoque deve ser um inteiro não negativo.');
        $r['estoque'] = (int)$r['estoque'];
        if ($r['ativo'] !== '' && !in_array($r['ativo'], ['0','1'], true)) throw new \RuntimeException('Ativo aceita 0, 1 ou vazio.');
        foreach (['peso_kg','comprimento_cm','largura_cm','altura_cm'] as $key) if ($r[$key] !== '') $r[$key] = $this->number($r[$key], 4, 99999);
        if (strlen($r['categorias']) > 3000) throw new \RuntimeException('Campo categorias muito longo.');
        if ($r['categorias'] !== '') foreach (explode('|', $r['categorias']) as $path) {
            $segments = array_map('trim', explode('>', $path));
            if (count($segments) > 4) throw new \RuntimeException('Use no máximo 4 níveis de categorias.');
            foreach ($segments as $name) if ($name === '' || mb_strlen($name, 'UTF-8') > 128) throw new \RuntimeException('Nome de categoria vazio ou muito longo.');
        }
        if ($r['imagens_adicionais'] !== '' && count(explode('|', $r['imagens_adicionais'])) > 12) throw new \RuntimeException('Use no máximo 12 imagens adicionais.');
        foreach (array_filter(array_merge([$r['imagem']], $r['imagens_adicionais'] !== '' ? explode('|', $r['imagens_adicionais']) : [])) as $image) $this->image($image);
        if ($r['seo'] !== '' && (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $r['seo']) || strlen($r['seo']) > 128)) throw new \RuntimeException('SEO: use até 128 caracteres, letras minúsculas sem acento, números e hífens.');
        return $r;
    }

    private function number(string $value, int $decimals, float $max): string {
        if (str_contains($value, ',')) {
            if (!preg_match('/^(?:\d+|\d{1,3}(?:\.\d{3})+),\d{1,' . $decimals . '}$/', $value)) throw new \RuntimeException('Número inválido: ' . $value);
            $value = str_replace(',', '.', str_replace('.', '', $value));
        } elseif (!preg_match('/^\d+(?:\.\d{1,' . $decimals . '})?$/', $value)) throw new \RuntimeException('Número inválido ou vazio: ' . $value);
        if ((float)$value > $max) throw new \RuntimeException('Número acima do limite permitido.');
        return number_format((float)$value, $decimals, '.', '');
    }

    private function image(string $path): void {
        if (!str_starts_with($path, 'catalog/') || strlen($path) > 255 || preg_match('~(?:^|/)\.\.?(?:/|$)|[\\\\:\x00-\x1f]~', $path)) throw new \RuntimeException('Imagem deve ser um caminho relativo dentro de image/catalog/.');
        $root = realpath(DIR_IMAGE); $file = realpath(DIR_IMAGE . $path);
        if (!$root || !$file || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file)) throw new \RuntimeException('Imagem não encontrada: ' . $path);
        $size = @getimagesize($file);
        if (!$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) throw new \RuntimeException('Imagem inválida: ' . $path);
    }

    private function findProduct(string $sku): int {
        $rows = $this->db->query("SELECT DISTINCT pc.product_id FROM `" . DB_PREFIX . "product_code` pc JOIN `" . DB_PREFIX . "product` p ON p.product_id=pc.product_id WHERE LOWER(pc.code)='sku' AND pc.value='" . $this->db->escape($sku) . "'")->rows;
        if (count($rows) > 1) throw new \RuntimeException('SKU associado a mais de um produto no OpenCart. Corrija o cadastro.');
        return $rows ? (int)$rows[0]['product_id'] : 0;
    }

    private function checkExisting(int $id): void {
        if (!$id) return;
        $r = $this->db->query("SELECT master_id FROM `" . DB_PREFIX . "product` WHERE product_id='" . $id . "'")->row;
        $children = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "product` WHERE master_id='" . $id . "'")->row;
        if ((int)$r['master_id'] || (int)$children['total']) throw new \RuntimeException('Produtos com variantes devem ser editados pelo cadastro de variantes do OpenCart.');
        $store = $this->db->query("SELECT product_id FROM `" . DB_PREFIX . "product_to_store` WHERE product_id='" . $id . "' AND store_id=0")->row;
        if (!$store) throw new \RuntimeException('Este SKU pertence a outra loja. O importador atende à loja padrão (0).');
    }

    private function unit(string $kind, string $unit, int $language_id): int {
        $r = $this->db->query("SELECT `" . $kind . "_class_id` AS id FROM `" . DB_PREFIX . $kind . "_class_description` WHERE LOWER(unit)='" . $unit . "' AND language_id='" . $language_id . "' ORDER BY `" . $kind . "_class_id` LIMIT 1")->row;
        if (!$r) throw new \RuntimeException('Cadastre a unidade ' . $unit . ' em Sistema > Localização antes de importar pesos ou dimensões.');
        return (int)$r['id'];
    }

    private function checkDimensions(array $r, int $id): void {
        $provided = array_filter([$r['comprimento_cm'], $r['largura_cm'], $r['altura_cm']], static fn($v) => $v !== '');
        if (!$id || !$provided || count($provided) === 3) return;
        $p = $this->db->query("SELECT length_class_id FROM `" . DB_PREFIX . "product` WHERE product_id='" . $id . "'")->row;
        if ((int)$p['length_class_id'] !== (int)$r['_length_class_id']) throw new \RuntimeException('Ao mudar a unidade de medidas, preencha comprimento_cm, largura_cm e altura_cm juntos.');
    }

    private function checkSeo(string $slug, int $id, int $language_id): void {
        if ($slug === '') return;
        $rows = $this->db->query("SELECT `key`,`value` FROM `" . DB_PREFIX . "seo_url` WHERE keyword='" . $this->db->escape($slug) . "' AND store_id=0 AND language_id='" . $language_id . "'")->rows;
        foreach ($rows as $r) if ($r['key'] !== 'product_id' || (int)$r['value'] !== $id || !$id) throw new \RuntimeException('URL SEO já utilizada: ' . $slug);
    }

    private function checkEngines(): void {
        $tables = ['product','product_description','product_code','product_to_store','product_to_category','product_image','category','category_description','category_path','category_to_store','manufacturer','manufacturer_to_store','seo_url','missflorida_import_job'];
        foreach ($tables as $table) {
            $r = $this->db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='" . $this->db->escape(DB_PREFIX . $table) . "'")->row;
            if (strtoupper($r['ENGINE'] ?? '') !== 'INNODB') throw new \RuntimeException('A tabela ' . $table . ' precisa existir e usar InnoDB. Instale o módulo e confira a base OpenCart 4.1.');
        }
    }

    private function writeProduct(array $r, int $id, int $language_id): void {
        $manufacturer_id = $r['marca'] !== '' ? $this->manufacturer($r['marca']) : 0;
        $category_ids = $r['categorias'] !== '' ? $this->categories($r['categorias'], $language_id) : [];
        $description = nl2br(htmlspecialchars($r['descricao'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        if (!$id) {
            $descriptions = [];
            foreach ($this->languages() as $lang=>$info) $descriptions[$lang] = ['name'=>$r['nome'],'description'=>$description,'tag'=>'','meta_title'=>$r['nome'],'meta_description'=>'','meta_keyword'=>''];
            $data = [
                'master_id'=>0,'model'=>$r['sku'],'location'=>'','variant'=>[],'override'=>[],
                'quantity'=>$r['estoque'],'minimum'=>1,'subtract'=>1,'stock_status_id'=>(int)$this->config->get('config_stock_status_id'),
                'date_available'=>date('Y-m-d'),'manufacturer_id'=>$manufacturer_id,'shipping'=>1,'price'=>$r['preco'],'points'=>0,
                'weight'=>$r['peso_kg'] !== '' ? $r['peso_kg'] : 0,'weight_class_id'=>$r['_weight_class_id'],
                'length'=>$r['comprimento_cm'] !== '' ? $r['comprimento_cm'] : 0,'width'=>$r['largura_cm'] !== '' ? $r['largura_cm'] : 0,'height'=>$r['altura_cm'] !== '' ? $r['altura_cm'] : 0,
                'length_class_id'=>$r['_length_class_id'],'status'=>$r['ativo'] !== '' ? (int)$r['ativo'] : 0,'tax_class_id'=>0,'sort_order'=>0,
                'image'=>$r['imagem'],'product_description'=>$descriptions,'product_code'=>[['code'=>'sku','value'=>$r['sku']]],'product_category'=>$category_ids,'product_store'=>[0]
            ];
            $id = $this->model_catalog_product->addProduct($data);
        } else {
            // The native editProduct deletes/recreates every association. Update imported fields only.
            $assign = ["price='" . (float)$r['preco'] . "'", "quantity='" . (int)$r['estoque'] . "'", 'date_modified=NOW()'];
            if ($r['ativo'] !== '') $assign[] = "status='" . (int)$r['ativo'] . "'";
            if ($r['marca'] !== '') $assign[] = "manufacturer_id='" . $manufacturer_id . "'";
            if ($r['imagem'] !== '') $assign[] = "image='" . $this->db->escape($r['imagem']) . "'";
            foreach (['peso_kg'=>'weight','comprimento_cm'=>'length','largura_cm'=>'width','altura_cm'=>'height'] as $key=>$column) if ($r[$key] !== '') $assign[] = "`" . $column . "`='" . (float)$r[$key] . "'";
            if ($r['peso_kg'] !== '') $assign[] = "weight_class_id='" . (int)$r['_weight_class_id'] . "'";
            if ($r['comprimento_cm'] !== '' || $r['largura_cm'] !== '' || $r['altura_cm'] !== '') $assign[] = "length_class_id='" . (int)$r['_length_class_id'] . "'";
            $this->db->query("UPDATE `" . DB_PREFIX . "product` SET " . implode(', ', $assign) . " WHERE product_id='" . $id . "'");
            $existing = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_description` WHERE product_id='" . $id . "' AND language_id='" . $language_id . "'")->row;
            if (!$existing) $this->model_catalog_product->addDescription($id, $language_id, ['name'=>$r['nome'],'description'=>$description,'tag'=>'','meta_title'=>$r['nome'],'meta_description'=>'','meta_keyword'=>'']);
            else {
                $set = "name='" . $this->db->escape($r['nome']) . "'";
                if ($r['descricao'] !== '') $set .= ", description='" . $this->db->escape($description) . "'";
                $this->db->query("UPDATE `" . DB_PREFIX . "product_description` SET " . $set . " WHERE product_id='" . $id . "' AND language_id='" . $language_id . "'");
            }
            if ($r['categorias'] !== '') {
                $this->db->query("DELETE FROM `" . DB_PREFIX . "product_to_category` WHERE product_id='" . $id . "'");
                foreach ($category_ids as $category_id) $this->model_catalog_product->addCategory($id, $category_id);
            }
        }
        if ($r['imagens_adicionais'] !== '') {
            $this->db->query("DELETE FROM `" . DB_PREFIX . "product_image` WHERE product_id='" . $id . "'");
            foreach (array_unique(explode('|', $r['imagens_adicionais'])) as $order=>$image) $this->model_catalog_product->addImage($id, ['image'=>$image,'sort_order'=>$order]);
        }
        if ($r['seo'] !== '') {
            $this->db->query("DELETE FROM `" . DB_PREFIX . "seo_url` WHERE `key`='product_id' AND `value`='" . $id . "' AND store_id=0 AND language_id='" . $language_id . "'");
            $this->model_design_seo_url->addSeoUrl('product_id', (string)$id, $r['seo'], 0, $language_id);
        }
    }

    private function manufacturer(string $name): int {
        $rows = $this->db->query("SELECT manufacturer_id FROM `" . DB_PREFIX . "manufacturer` WHERE name='" . $this->db->escape($name) . "'")->rows;
        if (count($rows)>1) throw new \RuntimeException('Há marcas duplicadas com este nome: ' . $name);
        $id = $rows ? (int)$rows[0]['manufacturer_id'] : $this->model_catalog_manufacturer->addManufacturer(['name'=>$name,'image'=>'','sort_order'=>0,'manufacturer_store'=>[0],'manufacturer_seo_url'=>[]]);
        $this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "manufacturer_to_store` SET manufacturer_id='" . $id . "', store_id=0");
        return $id;
    }

    private function categories(string $paths, int $language_id): array {
        $ids = [];
        foreach (explode('|', $paths) as $path) {
            $parent = 0;
            foreach (array_map('trim', explode('>', $path)) as $name) {
                $rows = $this->db->query("SELECT c.category_id FROM `" . DB_PREFIX . "category` c JOIN `" . DB_PREFIX . "category_description` cd ON cd.category_id=c.category_id WHERE c.parent_id='" . $parent . "' AND cd.language_id='" . $language_id . "' AND cd.name='" . $this->db->escape($name) . "'")->rows;
                if (count($rows)>1) throw new \RuntimeException('Categorias duplicadas neste caminho: ' . $path);
                if ($rows) $parent = (int)$rows[0]['category_id'];
                else {
                    $descriptions = [];
                    foreach ($this->languages() as $lang=>$info) $descriptions[$lang] = ['name'=>$name,'description'=>'','meta_title'=>$name,'meta_description'=>'','meta_keyword'=>''];
                    $parent = $this->model_catalog_category->addCategory(['parent_id'=>$parent,'image'=>'','sort_order'=>0,'status'=>1,'category_description'=>$descriptions,'category_store'=>[0],'category_seo_url'=>[]]);
                }
                $this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "category_to_store` SET category_id='" . $parent . "', store_id=0");
                $ids[] = $parent;
            }
        }
        return array_values(array_unique($ids));
    }
}
