/*
 * Tela do funcionário. Um passo por vez, poucos toques.
 *
 * Regras que moram aqui (o servidor valida tudo de novo, isto é só conforto):
 *  - unidade sem decimal não deixa digitar vírgula
 *  - a chave de idempotência nasce ao abrir a confirmação, então tocar duas
 *    vezes em CONFIRMAR não registra duas saídas
 */
'use strict';

(function () {
  var S = {
    csrf: '',
    funcionario: null,
    produto: null,
    tipo: null,
    quantidade: '',
    validade: '',
    chave: '',
    pin: '',
    funcionarioEscolhido: null,
    categoria: null,
    historico: []
  };

  var $ = function (id) { return document.getElementById(id); };
  var TELAS = ['tela-nome', 'tela-pin', 'tela-produto', 'tela-acao', 'tela-quantidade',
               'tela-validade', 'tela-confirma', 'tela-ok'];

  // ----------------------------------------------------------- utilidades

  function uuid() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return window.crypto.randomUUID();
    }
    var b = new Uint8Array(16);
    (window.crypto || window.msCrypto).getRandomValues(b);
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    var h = [];
    for (var i = 0; i < 16; i++) { h.push((b[i] + 0x100).toString(16).slice(1)); }
    return h.slice(0, 4).join('') + '-' + h.slice(4, 6).join('') + '-' + h.slice(6, 8).join('') +
           '-' + h.slice(8, 10).join('') + '-' + h.slice(10, 16).join('');
  }

  function dataBr(iso) {
    if (!iso || iso.length !== 10) { return '--/--/----'; }
    var p = iso.split('-');
    return p[2] + '/' + p[1] + '/' + p[0];
  }

  var carregandoContador = 0;
  function carregando(ligado) {
    carregandoContador += ligado ? 1 : -1;
    if (carregandoContador < 0) { carregandoContador = 0; }
    $('carregando').hidden = carregandoContador === 0;
  }

  var erroTimer = null;
  function mostrarErro(msg) {
    var caixa = $('erro');
    caixa.textContent = msg;
    caixa.hidden = false;
    clearTimeout(erroTimer);
    erroTimer = setTimeout(function () { caixa.hidden = true; }, 6000);
  }

  function api(caminho, opcoes) {
    opcoes = opcoes || {};
    var cfg = {
      method: opcoes.method || 'GET',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    };
    if (opcoes.corpo) {
      cfg.headers['Content-Type'] = 'application/json';
      cfg.headers['X-CSRF-Token'] = S.csrf;
      cfg.body = JSON.stringify(opcoes.corpo);
    }
    carregando(true);
    return fetch(caminho, cfg)
      .then(function (r) {
        return r.json().catch(function () {
          throw { erro: 'Sem resposta do servidor. Verifique a internet.' };
        }).then(function (d) {
          if (!d.ok) { throw d; }
          return d;
        });
      })
      .catch(function (e) {
        if (e && e.erro) { throw e; }
        throw { erro: 'Sem internet. Tente de novo.' };
      })
      .finally(function () { carregando(false); });
  }

  // ---------------------------------------------------------- navegação

  function ir(id, semHistorico) {
    TELAS.forEach(function (t) { $(t).hidden = (t !== id); });
    if (!semHistorico) {
      if (S.historico[S.historico.length - 1] !== id) { S.historico.push(id); }
    }
    var logado = !!S.funcionario;
    $('topo').hidden = !logado;
    $('btn-voltar').hidden = (id === 'tela-produto' || id === 'tela-ok');
    $('topo-titulo').textContent = logado ? S.funcionario.nome : 'Estoque';
    window.scrollTo(0, 0);
  }

  function voltar() {
    S.historico.pop();
    var anterior = S.historico[S.historico.length - 1] || 'tela-produto';
    ir(anterior, true);
  }

  // --------------------------------------------------------- 1. nome/PIN

  function telaNome(funcionarios) {
    var lista = $('lista-funcionarios');
    lista.textContent = '';
    if (!funcionarios.length) {
      var p = document.createElement('p');
      p.className = 'vazio';
      p.textContent = 'Nenhum funcionário cadastrado. Chame o responsável.';
      lista.appendChild(p);
    }
    funcionarios.forEach(function (f) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'item';
      b.textContent = f.nome;
      b.addEventListener('click', function () {
        S.funcionarioEscolhido = f;
        S.pin = '';
        desenharPin();
        $('pin-titulo').textContent = 'PIN de ' + f.nome;
        ir('tela-pin');
      });
      lista.appendChild(b);
    });
    S.historico = ['tela-nome'];
    ir('tela-nome', true);
  }

  function desenharPin() {
    var marcas = $('pin-marcas');
    marcas.textContent = '';
    for (var i = 0; i < S.pin.length; i++) {
      var d = document.createElement('span');
      d.className = 'pin-bolinha';
      marcas.appendChild(d);
    }
    marcas.setAttribute('aria-label', S.pin.length + ' dígitos digitados');
  }

  function montarTeclado(alvo, aoTocar, comVirgula) {
    alvo.textContent = '';
    var teclas = ['1', '2', '3', '4', '5', '6', '7', '8', '9', comVirgula ? ',' : '', '0', '⌫'];
    teclas.forEach(function (t) {
      var b = document.createElement('button');
      b.type = 'button';
      if (t === '') { b.className = 'tecla vazia'; b.disabled = true; b.setAttribute('aria-hidden', 'true'); }
      else if (t === '⌫') { b.className = 'tecla apagar'; b.setAttribute('aria-label', 'Apagar'); }
      else { b.className = 'tecla'; }
      b.textContent = t;
      if (t !== '') { b.addEventListener('click', function () { aoTocar(t); }); }
      alvo.appendChild(b);
    });
  }

  function entrarComPin(digito) {
    if (digito === '⌫') { S.pin = S.pin.slice(0, -1); desenharPin(); return; }
    if (S.pin.length >= 8) { return; }
    S.pin += digito;
    desenharPin();
    if (S.pin.length >= 4) {
      // Tenta assim que chega a 4 dígitos: um toque a menos.
      api('api/login.php', { method: 'POST', corpo: { funcionario_id: S.funcionarioEscolhido.id, pin: S.pin } })
        .then(function (d) {
          S.funcionario = d.funcionario;
          S.csrf = d.csrf;
          S.pin = '';
          S.historico = ['tela-produto'];
          ir('tela-produto', true);
          buscarProdutos('');
        })
        .catch(function (e) {
          S.pin = '';
          desenharPin();
          mostrarErro(e.erro || 'PIN incorreto.');
        });
    }
  }

  // ----------------------------------------------------------- 3. produto

  var buscaTimer = null;
  function buscarProdutos(termo) {
    var url = 'api/produtos.php?busca=' + encodeURIComponent(termo || '');
    if (S.categoria) { url += '&categoria_id=' + encodeURIComponent(S.categoria); }
    api(url)
      .then(function (d) {
        desenharFiltros(d.categorias);
        desenharProdutos(d.produtos, d.cortou, d.limite);
      })
      .catch(function (e) { mostrarErro(e.erro || 'Não consegui carregar os produtos.'); });
  }

  function desenharFiltros(categorias) {
    var alvo = $('filtros');
    if (alvo.dataset.pronto === '1') { return; }
    alvo.dataset.pronto = '1';
    alvo.textContent = '';
    var todas = [{ id: null, nome: 'Todas' }].concat(categorias);
    todas.forEach(function (c) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'chip';
      b.textContent = c.nome;
      b.setAttribute('aria-pressed', String(S.categoria === c.id));
      b.addEventListener('click', function () {
        S.categoria = c.id;
        Array.prototype.forEach.call(alvo.children, function (o) { o.setAttribute('aria-pressed', 'false'); });
        b.setAttribute('aria-pressed', 'true');
        buscarProdutos($('busca').value);
      });
      alvo.appendChild(b);
    });
  }

  function desenharProdutos(produtos, cortou, limite) {
    var lista = $('lista-produtos');
    lista.textContent = '';

    // Com 195 produtos a lista nao cabe inteira. Sem este aviso, quem procura
    // um produto do fim do alfabeto conclui que ele nao existe.
    if (cortou) {
      var aviso = document.createElement('p');
      aviso.className = 'aviso-lista';
      aviso.textContent = 'Mostrando os primeiros ' + limite + '. Digite o nome para achar o resto.';
      lista.appendChild(aviso);
    }

    if (!produtos.length) {
      var p = document.createElement('p');
      p.className = 'vazio';
      p.textContent = 'Nenhum produto com esse nome.';
      lista.appendChild(p);
      return;
    }
    produtos.forEach(function (prod) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'item';

      var texto = document.createElement('span');
      texto.className = 'item-texto';
      var nome = document.createElement('span');
      nome.className = 'item-nome';
      nome.textContent = prod.nome;
      var det = document.createElement('span');
      det.className = 'detalhe';
      det.textContent = prod.categoria;
      texto.appendChild(nome);
      texto.appendChild(det);

      // O saldo aparece aqui para o funcionário não precisar abrir produto
      // por produto só para ver quanto tem.
      var valor = document.createElement('span');
      valor.className = 'item-valor';
      var saldo = document.createElement('span');
      saldo.className = 'item-saldo' + (prod.disponivel_mil > 0 ? '' : ' zero');
      saldo.textContent = prod.disponivel + ' ' + prod.unidade_sigla;
      valor.appendChild(saldo);
      if (prod.vencido_mil > 0) {
        var venc = document.createElement('span');
        venc.className = 'item-vencido';
        venc.textContent = prod.vencido + ' vencido';
        valor.appendChild(venc);
      }

      b.appendChild(texto);
      b.appendChild(valor);
      b.addEventListener('click', function () { abrirProduto(prod.id); });
      lista.appendChild(b);
    });
  }

  // ------------------------------------------------------------ 4. ação

  function abrirProduto(id) {
    api('api/produto.php?id=' + encodeURIComponent(id))
      .then(function (d) {
        S.produto = d.produto;
        S.produto.disponivel = d.disponivel;
        S.produto.vencido = d.vencido_em_estoque;
        $('acao-produto').textContent = d.produto.nome;
        $('acao-saldo').textContent = d.disponivel;
        $('acao-categoria').textContent = d.produto.categoria;

        var temVencido = d.lotes_vencidos.length > 0;
        var aviso = $('acao-aviso');
        aviso.hidden = !temVencido;
        if (temVencido) {
          aviso.textContent = d.vencido_em_estoque + ' vencido no estoque. Avise o responsável para dar baixa.';
        }

        desenharLotes(d);
        ir('tela-acao');
      })
      .catch(function (e) { mostrarErro(e.erro || 'Não consegui abrir o produto.'); });
  }

  /**
   * Lotes do produto. O funcionário não escolhe lote (o sistema tira do que
   * vence primeiro), mas ver as datas evita a pergunta "quanto desse aqui
   * ainda dá para usar".
   */
  function desenharLotes(d) {
    var ul = $('acao-lotes');
    ul.textContent = '';

    var linhas = [];
    d.lotes_vencidos.forEach(function (l) { linhas.push({ l: l, venceu: true }); });
    d.lotes.forEach(function (l, i) { linhas.push({ l: l, venceu: false, proximo: i === 0 }); });

    // Produto sem validade tem um lote só, sem data: não vale a tabela.
    var semData = linhas.length === 0 || (linhas.length === 1 && !linhas[0].l.validade);
    ul.hidden = semData;
    if (semData) { return; }

    var cab = document.createElement('li');
    cab.className = 'cabecalho';
    var c1 = document.createElement('span');
    c1.textContent = 'Vence em';
    var c2 = document.createElement('span');
    c2.textContent = 'Quantidade';
    cab.appendChild(c1);
    cab.appendChild(c2);
    ul.appendChild(cab);

    linhas.forEach(function (linha) {
      var li = document.createElement('li');
      li.className = linha.venceu ? 'venceu' : (linha.proximo ? 'proximo' : '');
      var data = document.createElement('span');
      data.textContent = (linha.venceu ? 'venceu ' : '') + dataBr(linha.l.validade);
      var qtd = document.createElement('span');
      qtd.className = 'qtd';
      qtd.textContent = linha.l.saldo + ' ' + d.produto.unidade;
      li.appendChild(data);
      li.appendChild(qtd);
      ul.appendChild(li);
    });
  }

  function escolherTipo(tipo) {
    S.tipo = tipo;
    S.quantidade = '';
    S.validade = '';
    var rotulo = tipo === 'ENTRADA' ? 'Entrada' : 'Saída';
    $('qtd-titulo').textContent = rotulo + ' de ' + S.produto.nome + ': quanto?';
    $('visor').textContent = '0';
    montarTeclado($('teclado-qtd'), digitarQuantidade, S.produto.permite_decimal);
    ir('tela-quantidade');
  }

  // ------------------------------------------------------- 5. quantidade

  function digitarQuantidade(t) {
    if (t === '⌫') {
      S.quantidade = S.quantidade.slice(0, -1);
    } else if (t === ',') {
      if (S.quantidade.indexOf(',') === -1 && S.quantidade !== '') { S.quantidade += ','; }
    } else {
      var casas = S.quantidade.split(',')[1];
      if (casas !== undefined && casas.length >= 3) { return; }
      if (S.quantidade === '0') { S.quantidade = ''; }
      if (S.quantidade.replace(',', '').length >= 9) { return; }
      S.quantidade += t;
    }
    $('visor').textContent = (S.quantidade || '0') + ' ' + S.produto.unidade;
  }

  function confirmarQuantidade() {
    var limpo = S.quantidade.replace(',', '.');
    if (!limpo || isNaN(parseFloat(limpo)) || parseFloat(limpo) <= 0) {
      mostrarErro('Digite uma quantidade maior que zero.');
      return;
    }
    if (S.tipo === 'ENTRADA' && S.produto.controla_validade) {
      $('validade').value = '';
      $('validade').min = new Date().toISOString().slice(0, 10);
      $('data-grande').textContent = '--/--/----';
      $('dica-validade').textContent = 'Olhe a embalagem e digite a data de vencimento.';
      ir('tela-validade');
    } else {
      abrirConfirmacao();
    }
  }

  // --------------------------------------------------------- 6. validade

  function confirmarValidade() {
    if (!$('validade').value) {
      mostrarErro('Informe a data de vencimento.');
      return;
    }
    S.validade = $('validade').value;
    abrirConfirmacao();
  }

  // ------------------------------------------------------ 7. confirmação

  function linhaResumo(rotulo, valor, destaque) {
    var dt = document.createElement('dt');
    dt.textContent = rotulo;
    var dd = document.createElement('dd');
    dd.textContent = valor;
    if (destaque) { dd.className = 'destaque'; }
    $('resumo').appendChild(dt);
    $('resumo').appendChild(dd);
  }

  function abrirConfirmacao(confirmado) {
    // A chave nasce aqui: tocar duas vezes em CONFIRMAR usa a MESMA chave,
    // e o servidor recusa a segunda.
    if (!confirmado) { S.chave = uuid(); }

    var resumo = $('resumo');
    resumo.textContent = '';
    var rotulo = S.tipo === 'ENTRADA' ? 'Entrada' : 'Saída';
    linhaResumo('Produto', S.produto.nome);
    linhaResumo('Operação', rotulo);
    linhaResumo('Quantidade', S.quantidade + ' ' + S.produto.unidade, true);
    if (S.validade) { linhaResumo('Vence em', dataBr(S.validade), true); }
    linhaResumo('Responsável', S.funcionario.nome);
    ir('tela-confirma');
  }

  function enviar(confirmado) {
    var corpo = {
      produto_id: S.produto.id,
      tipo: S.tipo,
      quantidade: S.quantidade,
      validade: S.validade || '',
      observacao: '',
      chave: S.chave,
      confirmado: confirmado === true
    };

    $('btn-confirmar').disabled = true;

    api('api/movimentacao.php', { method: 'POST', corpo: corpo })
      .then(function (d) {
        var m = d.movimentacao || {};
        $('ok-titulo').textContent = d.repetido ? 'Já estava registrado' : 'Registrado';
        $('ok-detalhe').textContent = d.repetido
          ? 'Essa operação já tinha sido gravada. Nada foi duplicado.'
          : (m.quantidade || '') + ' de ' + S.produto.nome + '. Saldo agora: ' + (m.saldo_depois || '-') + '.';
        ir('tela-ok');
      })
      .catch(function (e) {
        if (e.confirmar) {
          // Data longe demais: mostra de novo, grande, e pede OK.
          $('dica-validade').textContent = e.erro;
          $('data-grande').textContent = e.validade_br || dataBr(S.validade);
          $('btn-validade-ok').textContent = 'Sim, a data está certa';
          $('btn-validade-ok').dataset.confirmado = '1';
          ir('tela-validade');
          return;
        }
        mostrarErro(e.erro || 'Não consegui registrar.');
      })
      .finally(function () { $('btn-confirmar').disabled = false; });
  }

  function recomecar() {
    S.produto = null;
    S.tipo = null;
    S.quantidade = '';
    S.validade = '';
    S.chave = '';
    $('btn-validade-ok').textContent = 'Confirmar data';
    delete $('btn-validade-ok').dataset.confirmado;
    S.historico = ['tela-produto'];
    ir('tela-produto', true);
    $('busca').value = '';
    buscarProdutos('');
  }

  // ------------------------------------------------------------- ligação

  function ligarEventos() {
    $('btn-voltar').addEventListener('click', voltar);

    $('btn-sair').addEventListener('click', function () {
      api('api/sair.php', { method: 'POST', corpo: {} })
        .catch(function () {})
        .then(function () { window.location.reload(); });
    });

    $('busca').addEventListener('input', function () {
      var v = this.value;
      clearTimeout(buscaTimer);
      buscaTimer = setTimeout(function () { buscarProdutos(v); }, 250);
    });

    Array.prototype.forEach.call(document.querySelectorAll('[data-tipo]'), function (b) {
      b.addEventListener('click', function () { escolherTipo(b.dataset.tipo); });
    });

    $('btn-qtd-ok').addEventListener('click', confirmarQuantidade);

    $('validade').addEventListener('change', function () {
      $('data-grande').textContent = dataBr(this.value);
    });

    $('btn-validade-ok').addEventListener('click', function () {
      if (this.dataset.confirmado === '1') { enviar(true); return; }
      confirmarValidade();
    });

    $('btn-confirmar').addEventListener('click', function () { enviar(false); });
    $('btn-cancelar').addEventListener('click', recomecar);
    $('btn-novo').addEventListener('click', recomecar);
  }

  function iniciar() {
    ligarEventos();
    montarTeclado($('teclado-pin'), entrarComPin, false);

    api('api/sessao.php')
      .then(function (d) {
        S.csrf = d.csrf;
        if (d.logado) {
          S.funcionario = d.funcionario;
          S.historico = ['tela-produto'];
          ir('tela-produto', true);
          buscarProdutos('');
        } else {
          telaNome(d.funcionarios || []);
        }
      })
      .catch(function (e) { mostrarErro(e.erro || 'Não consegui falar com o servidor.'); });

    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.register('sw.js').catch(function () {});
    }
  }

  document.addEventListener('DOMContentLoaded', iniciar);
})();
