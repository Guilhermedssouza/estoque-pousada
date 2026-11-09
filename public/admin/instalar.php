<?php
/**
 * Criação do PRIMEIRO administrador.
 *
 * Só funciona enquanto a tabela `administrador` está vazia. Depois disso a
 * página se recusa a fazer qualquer coisa, então não vira porta dos fundos.
 * Ainda assim: apague este arquivo do servidor depois de usar (DEPLOY.md).
 *
 * Formulário HTML comum, sem JavaScript: é a única tela do sistema que
 * precisa funcionar antes de existir sessão de verdade.
 */
declare(strict_types=1);

require __DIR__ . '/../_carregar.php';

use Estoque\ErroDeNegocio;
use Estoque\Http;
use Estoque\ServicoAuth;

/** @var Estoque\RepositorioAdmin $REPO_ADMIN */
/** @var Estoque\Relogio $RELOGIO */

$jaInstalado = $REPO_ADMIN->totalAdministradores() > 0;
$erro = null;
$pronto = false;

if (!$jaInstalado && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        $enviado = (string) ($_POST['csrf'] ?? '');
        if (!hash_equals(Http::tokenCsrf(), $enviado)) {
            throw new ErroDeNegocio('Formulário expirou. Recarregue a página.', 'csrf');
        }

        $usuario = trim((string) ($_POST['usuario'] ?? ''));
        $senha   = (string) ($_POST['senha'] ?? '');
        $repetir = (string) ($_POST['repetir'] ?? '');

        if (!preg_match('/^[a-zA-Z0-9._-]{3,60}$/', $usuario)) {
            throw new ErroDeNegocio('Usuário: de 3 a 60 caracteres, só letras, números, ponto, hífen ou sublinhado.', 'usuario');
        }
        if ($senha !== $repetir) {
            throw new ErroDeNegocio('As duas senhas não são iguais.', 'senha');
        }

        $id = $REPO_ADMIN->criarAdministrador($usuario, ServicoAuth::hashDeSenha($senha), $RELOGIO->agoraUtc());
        $REPO_ADMIN->registrarAcaoAdmin($id, 'admin.criar', 'administrador', $id, $usuario, Http::ip(), $RELOGIO->agoraUtc());

        $pronto = true;
    } catch (\Throwable $e) {
        $erro = $e instanceof ErroDeNegocio ? $e->getMessage() : 'Não consegui criar o administrador.';
        if (!$e instanceof ErroDeNegocio) {
            error_log('[estoque] instalar: ' . $e->getMessage());
        }
    }
}

$token = Http::tokenCsrf();
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalar — Estoque da Pousada</title>
<link rel="stylesheet" href="assets/admin.css?v=1">
</head>
<body class="tela-entrada">
<main class="caixa-entrada">
  <h1>Estoque da Pousada</h1>

<?php if ($jaInstalado): ?>
  <p class="aviso-bloqueio">O administrador já foi criado. Esta página não faz mais nada.</p>
  <p class="dica">Apague o arquivo <code>admin/instalar.php</code> do servidor.</p>
  <p><a class="link" href="index.php">Ir para o painel</a></p>

<?php elseif ($pronto): ?>
  <p class="aviso-ok">Administrador criado.</p>
  <p class="dica"><strong>Apague agora o arquivo <code>admin/instalar.php</code> do servidor.</strong></p>
  <p><a class="link" href="index.php">Entrar no painel</a></p>

<?php else: ?>
  <h2>Criar o administrador</h2>
  <p class="dica">Esta tela só funciona uma vez. Depois disso ela se tranca sozinha.</p>

  <?php if ($erro !== null): ?>
    <p class="aviso-erro-form"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></p>
  <?php endif; ?>

  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">

    <label for="usuario">Usuário</label>
    <input id="usuario" name="usuario" type="text" required minlength="3" maxlength="60"
           pattern="[a-zA-Z0-9._\-]+" value="<?= htmlspecialchars((string) ($_POST['usuario'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">

    <label for="senha">Senha (mínimo 10 caracteres)</label>
    <input id="senha" name="senha" type="password" required minlength="10" autocomplete="new-password">

    <label for="repetir">Repita a senha</label>
    <input id="repetir" name="repetir" type="password" required minlength="10" autocomplete="new-password">

    <button type="submit" class="botao-principal">Criar administrador</button>
  </form>
<?php endif; ?>
</main>
</body>
</html>
