<?php
namespace Opencart\Catalog\Controller\Extension\Missflorida\Startup;
class Urls extends \Opencart\System\Engine\Controller {
    private array $map=[];
    public function index(): void {
        if ($this->config->get('config_theme')!=='missflorida' || !$this->config->get('theme_missflorida_status')) return;
        $this->map=json_decode((string)file_get_contents(DIR_EXTENSION.'missflorida/catalog/urls-1.0.11.json'),true)?:[];
        if ((int)($this->map['store_id']??-1)!==(int)$this->config->get('config_store_id')) return;
        if (isset($this->request->get['mf_path'])) {
            $path=trim((string)$this->request->get['mf_path'],'/');$lang=(string)$this->config->get('config_language');
            $record=$this->map['paths'][$lang][$path]??null;
            unset($this->request->get['mf_path'],$this->request->get['_route_']);
            if ($record) {
                // The path is authoritative; query parameters cannot replace the entity.
                $this->request->get['route']=$record['route'];
                foreach ($record['args'] as $key=>$value) $this->request->get[$key]=$value;
            } else $this->request->get['route']=$this->config->get('action_error');
        }
        $this->url->addRewrite($this);
        $uri=$this->request->server['REQUEST_URI']??'';
        $method=$this->request->server['REQUEST_METHOD']??'GET';
        $path=parse_url($uri,PHP_URL_PATH)?:'/';
        $route=$this->request->get['route']??'';
        $public=['common/home','product/product','product/category','information/information','information/contact','extension/missflorida/product/catalogo','product/manufacturer','product/manufacturer.info','product/compare','product/search'];
        if (in_array($method,['GET','HEAD'],true) && in_array($route,$public,true) && (str_ends_with($path,'/index.php') || preg_match('~/contato/en-gb/?$~',$path))) {
            $args=$this->request->get;unset($args['route'],$args['_route_'],$args['mf_path']);
            $target=$this->url->link($route,$args,true);
            if (parse_url($target,PHP_URL_PATH)!==$path) $this->response->redirect($target,301);
        }
    }
    public function rewrite(string $link): string {
        $link=str_replace('&amp;','&',$link);$info=parse_url($link);if (!$info) return $link;
        $query=[];parse_str($info['query']??'',$query);
        $lang=$query['language']??$this->config->get('config_language');
        $route=$query['route']??'';
        $parts=explode('/',trim($info['path']??'','/'));
        foreach ($this->map['aliases']??[] as $alias) {
            if (!in_array($alias['keyword'],$parts,true)) continue;
            if ($alias['key']==='language') $lang=$alias['value'];
            elseif (!isset($query[$alias['key']])) $query[$alias['key']]=$alias['value'];
        }
        $route=$query['route']??$route;
        if (preg_match('~/contato(?:/(en-gb))?/?$~',$info['path']??'',$match)) { $route='information/contact';if (!empty($match[1])) $lang='en-gb'; }
        if (!in_array($lang,['pt-br','en-gb'],true)) return $link;
        $key=$route;$field=null;
        foreach (['product/product'=>'product_id','product/category'=>'path','information/information'=>'information_id','product/manufacturer.info'=>'manufacturer_id'] as $r=>$f) {
            if ($route===$r) { if (!isset($query[$f]) || !is_scalar($query[$f])) return $link;$field=$f;$value=(string)$query[$f];if ($f==='path') { $chain=explode('_',$value);$value=(string)end($chain); }$key.='|'.$value;break; }
        }
        if (!isset($this->map['links'][$lang][$key])) return $link;
        unset($query['route'],$query['language'],$query['_route_'],$query['mf_path']);if ($field) unset($query[$field]);
        $base=rtrim((string)$this->config->get('config_url'),'/');
        $url=$route==='information/contact'&&$lang==='pt-br' ? $base.'/contato' : $base.($lang==='en-gb'?'/en':'/pt').($this->map['links'][$lang][$key]!==''?'/'.$this->map['links'][$lang][$key]:'');
        if ($query) $url.='?'.http_build_query($query);
        return $url;
    }
}
