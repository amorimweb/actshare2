<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/configuracoes.php';

// Endpoint público (sem exigir admin) — o modal "Comprar mais prazo" é usado
// pelo gestor (e pelo aluno) no carrinho/checkout, não só no painel admin.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') methodNotAllowed();

$db = getDB();
$config = getConfiguracoes($db);

jsonOk([
    'comprar_mais_prazo_texto'         => $config['comprar_mais_prazo_texto'] ?? '',
    'comprar_mais_prazo_opcao1_meses'  => (int)($config['comprar_mais_prazo_opcao1_meses'] ?? 0),
    'comprar_mais_prazo_opcao1_preco'  => (float)($config['comprar_mais_prazo_opcao1_preco'] ?? 0),
    'comprar_mais_prazo_opcao2_meses'  => (int)($config['comprar_mais_prazo_opcao2_meses'] ?? 0),
    'comprar_mais_prazo_opcao2_preco'  => (float)($config['comprar_mais_prazo_opcao2_preco'] ?? 0),
]);
