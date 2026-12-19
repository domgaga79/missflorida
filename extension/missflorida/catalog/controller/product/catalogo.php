<?php
namespace Opencart\Catalog\Controller\Extension\Missflorida\Product;

class Catalogo extends \Opencart\System\Engine\Controller {
    public function index(): void {
        $this->document->setTitle('Produtos | Miss Flórida Professional');
        $this->load->model('catalog/product');
        $this->load->model('tool/image');
        $sort = (string)($this->request->get['sort'] ?? 'p.date_added');
        if (!in_array($sort, ['p.date_added','pd.name','p.price','p.sort_order'], true)) $sort = 'p.date_added';
        $order = strtoupper((string)($this->request->get['order'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $page = max(1, (int)($this->request->get['page'] ?? 1));
        $limit = 12;
        $data['products'] = [];
        foreach ($this->model_catalog_product->getProducts(['sort'=>$sort,'order'=>$order,'start'=>($page-1)*$limit,'limit'=>$limit]) as $p) {
            $price = false; $special = false;
            if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
                $price = $this->currency->format($this->tax->calculate($p['price'], $p['tax_class_id'], (bool)$this->config->get('config_tax')), $this->session->data['currency']);
                if ((float)$p['special']) $special = $this->currency->format($this->tax->calculate($p['special'], $p['tax_class_id'], (bool)$this->config->get('config_tax')), $this->session->data['currency']);
            }
            $image = is_file(DIR_IMAGE . (string)$p['image']) ? $p['image'] : 'placeholder.png';
            $data['products'][] = $this->load->controller('product/thumb', [
                'product_id'=>$p['product_id'],'name'=>$p['name'],'description'=>oc_substr(trim(strip_tags(html_entity_decode($p['description'], ENT_QUOTES, 'UTF-8'))),0,100),
                'thumb'=>$this->model_tool_image->resize($image,500,500),'price'=>$price,'special'=>$special,'tax'=>false,
                'minimum'=>$p['minimum'],'rating'=>$p['rating'],'href'=>$this->link('product/product','language='.$this->config->get('config_language').'&product_id='.$p['product_id'])
            ]);
        }
        $total = $this->model_catalog_product->getTotalProducts([]);
        $base = 'language=' . $this->config->get('config_language');
        $route = 'extension/missflorida/product/catalogo';
        $data['sorts'] = [];
        foreach ([['Novidades','p.date_added','DESC'],['Nome: A a Z','pd.name','ASC'],['Menor preço','p.price','ASC'],['Maior preço','p.price','DESC']] as $s) {
            $data['sorts'][] = ['name'=>$s[0],'href'=>$this->link($route,$base.'&sort='.$s[1].'&order='.$s[2]),'selected'=>$sort===$s[1]&&$order===$s[2]];
        }
        $data['total'] = $total;
        $data['pagination'] = $this->load->controller('common/pagination', ['total'=>$total,'page'=>$page,'limit'=>$limit,'url'=>$this->link($route,$base.'&sort='.$sort.'&order='.$order.'&page={page}')]);
        $data['header'] = $this->load->controller('common/header');
        $data['footer'] = $this->load->controller('common/footer');
        $this->response->setOutput($this->load->view('extension/missflorida/product/catalogo', $data));
    }
    private function link(string $route, string $args): string {
        return $this->url->link($route, $args, true);
    }

}
