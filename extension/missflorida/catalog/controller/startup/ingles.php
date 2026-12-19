<?php
namespace Opencart\Catalog\Controller\Extension\Missflorida\Startup;

/** English storefront text adapter. GPL-3.0. No catalog data is overwritten. */
class Ingles extends \Opencart\System\Engine\Controller {
    private array $dictionary = [];

    private function english(): bool {
        return str_starts_with((string)$this->config->get('config_language'), 'en-');
    }

    public function index(): void {
        if (!$this->english() || $this->config->get('config_theme') !== 'missflorida' || !$this->config->get('theme_missflorida_status')) return;
        $this->event->register('view/*/before', new \Opencart\System\Engine\Action('extension/missflorida/startup/ingles.before'), 2000);
        $this->event->register('view/*/after', new \Opencart\System\Engine\Action('extension/missflorida/startup/ingles.after'), 2000);
        $this->event->register('controller/*/after', new \Opencart\System\Engine\Action('extension/missflorida/startup/ingles.response'), 2000);
    }

    private function map(): array {
        if (!$this->dictionary) {
            $path = DIR_EXTENSION . 'missflorida/catalog/language/missflorida-ingles-1.0.10.json';
            $data = json_decode((string)file_get_contents($path), true);
            $this->dictionary = is_array($data) ? $data : [];
        }
        return $this->dictionary;
    }

    public function before(string &$route, array &$args, string &$code, mixed &$output): void {
        if (!$this->english() || empty($args['mf_consulta_externa']) || empty($args['mf_consulta_url'])) return;
        $url = html_entity_decode($args['mf_consulta_url'], ENT_QUOTES, 'UTF-8');
        $info = parse_url($url);
        if (!$info || ($info['host'] ?? '') !== 'wa.me' || !preg_match('~^/[0-9]{10,15}$~', $info['path'] ?? '')) return;
        $name = $args['name'] ?? $args['heading_title'] ?? 'this product';
        $name = strtr(html_entity_decode((string)$name, ENT_QUOTES, 'UTF-8'), $this->map());
        $query = []; parse_str($info['query'] ?? '', $query);
        $query['text'] = 'Hello! I would like to ask about the price and availability of ' . $name . '. I saw it in the Miss Flórida store.';
        $args['mf_consulta_url'] = 'https://wa.me' . $info['path'] . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private function text(string $text, bool $attribute = false): string {
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $translated = strtr($decoded, $this->map());
        if ($translated === $decoded) return $text;
        return htmlspecialchars($translated, $attribute ? ENT_QUOTES | ENT_SUBSTITUTE : ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function html(string $html): string {
        if (!$this->english()) return $html;
        // Preserve script/style bodies, HTML structure, URLs, inputs and data values.
        $tokens = preg_split('~(<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>|<textarea\b[^>]*>.*?</textarea\s*>|<!--.*?-->|<(?:"[^"]*"|\x27[^\x27]*\x27|[^\x27">])*>)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($tokens === false) return $html;
        foreach ($tokens as &$token) {
            if ($token === '') continue;
            if ($token[0] !== '<') { $token = $this->text($token); continue; }
            if (preg_match('~^<(?:script|style|textarea)\b|^<!--~i', $token)) continue;
            $token = preg_replace_callback('~(\s(?:alt|title|aria-label|placeholder|content)\s*=\s*)(["\x27])(.*?)\2~is', function(array $match): string {
                if (preg_match('~^https?://~i', html_entity_decode($match[3], ENT_QUOTES, 'UTF-8'))) return $match[0];
                return $match[1] . $match[2] . $this->text($match[3], true) . $match[2];
            }, $token) ?? $token;
        }
        unset($token);
        return implode('', $tokens);
    }

    public function after(string &$route, array &$args, string &$output): void {
        if (!$this->english()) return;
        $output = $this->html($output);
        if (in_array($route, ['common/footer', 'extension/missflorida/common/footer'], true)) {
            $src = htmlspecialchars(rtrim((string)$this->config->get('config_url'), '/') . '/extension/missflorida/catalog/view/javascript/missflorida-ingles-1.0.10.js', ENT_QUOTES, 'UTF-8');
            $output = str_replace('</body>', '<script src="' . $src . '"></script></body>', $output);
        }
    }

    public function response(string &$route, array &$args, mixed &$output): void {
        if (!$this->english()) return;
        $body = $this->response->getOutput();
        if (!is_string($body) || !str_starts_with(ltrim($body), '{')) return;
        $json = json_decode($body, true);
        if (!is_array($json)) return;
        $original = $json;
        foreach (['error', 'success'] as $key) {
            if (!isset($json[$key])) continue;
            if (is_string($json[$key])) $json[$key] = strtr($json[$key], $this->map());
            elseif (is_array($json[$key])) array_walk_recursive($json[$key], function (&$value): void { if (is_string($value)) $value = strtr($value, $this->map()); });
        }
        if ($json !== $original) $this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
