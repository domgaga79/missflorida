# Dependências da instalação OpenCart

Este diretório versiona o manifesto e o lock efetivamente utilizados na instalação Miss Florida (exportados em 20/12/2026). O repositório contém a extensão/tema, não uma distribuição completa do OpenCart.

- No servidor, o manifesto está na raiz da instalação OpenCart; o `vendor-dir` configurado é `upload/system/storage/vendor/`.
- A instalação cPanel mantém as dependências efetivas em armazenamento externo (`storage_miss/vendor`). O caminho do manifesto não deve ser usado como destino de implantação sem verificar a configuração da instalação.
- O lock atualizado utiliza PHP 8.4; o teste isolado foi realizado com PHP 8.4.29. Não substitua a pasta vendor de uma instalação com outra versão do PHP sem validar os requisitos da plataforma.
- A auditoria usa exclusivamente o lock. Não executa deploy, não instala dependências nem inclui configurações, chaves ou dados da loja.
