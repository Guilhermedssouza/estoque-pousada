/*
 * Conferência de estoque: só o botão de imprimir. A CSP do painel não
 * aceita script nem estilo embutido, então nada de onclick na página —
 * tudo aqui, num arquivo externo, como o resto do painel já faz.
 */
'use strict';
(function () {
  var botao = document.getElementById('btn-imprimir');
  if (botao) {
    botao.addEventListener('click', function () { window.print(); });
  }
})();
