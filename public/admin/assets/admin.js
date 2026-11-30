/*
 * Painel do responsável.
 *
 * Gráficos desenhados à mão em SVG: a política de segurança da página
 * (CSP) só aceita script do próprio servidor, então nada de biblioteca de
 * CDN — e assim o painel também abre sem internet externa.
 *
 * Regra do painel: CONTA produtos e lotes, nunca soma quantidades de
 * unidades diferentes. Quantidade só aparece quando é de um produto só.
 */
'use strict';

(function () {

  var S = { csrf: '', admin: null, aba: 'painel', produtos: [], log: 'acesso', pagHist: 1, pagLog: 1 };
  var CORES = { comEstoque: '#0e8a67', semEstoque: '#b45309' };

  var $ = function (id) { return document.getElementById(id); };
  var el = function (tag, classe, texto) {
    var e = document.createElement(tag);
    if (classe) { e.className = classe; }
    if (texto !== undefined && texto !== null) { e.textContent = String(texto); }
    return e;
  };

  // ------------------------------------------------------------ apoio

  function uuid() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') { return window.crypto.randomUUID(); }
    var b = new Uint8Array(16);
    window.crypto.getRandomValues(b);
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    var h = [];
    for (var i = 0; i < 16; i++) { h.push((b[i] + 0x100).toString(16).slice(1)); }
    return h.slice(0, 4).join('') + '-' + h.slice(4, 6).join('') + '-' + h.slice(6, 8).join('') +
           '-' + h.slice(8, 10).join('') + '-' + h.slice(10, 16).join('');
  }

  var contador = 0;
  function carregando(on) {
    contador += on ? 1 : -1;
    if (contador < 0) { contador = 0; }
    $('carregando').hidden = contador === 0;
  }

  var tErro = null, tOk = null;
  function erro(msg) {
    var c = $('erro');
    c.textContent = msg;
    c.hidden = false;
    clearTimeout(tErro);
    tErro = setTimeout(function () { c.hidden = true; }, 7000);
  }
  function ok(msg) {
    var c = $('ok');
    c.textContent = msg;
    c.hidden = false;
    clearTimeout(tOk);
    tOk = setTimeout(function () { c.hidden = true; }, 4000);
  }

  function api(caminho, opcoes) {
    opcoes = opcoes || {};
    var cfg = { method: opcoes.method || 'GET', credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (opcoes.corpo) {
      cfg.headers['Content-Type'] = 'application/json';
      cfg.headers['X-CSRF-Token'] = S.csrf;
      cfg.body = JSON.stringify(opcoes.corpo);
    }
    carregando(true);
    return fetch(caminho, cfg)
      .then(function (r) {
        return r.json().catch(function () { throw { erro: 'Sem resposta do servidor.' }; })
          .then(function (d) {
            if (!d.ok) {
              if (d.codigo === 'sem_sessao') { mostrarLogin(); }
              throw d;
            }
            return d;
          });
      })
      .catch(function (e) { throw (e && e.erro) ? e : { erro: 'Sem conexão com o servidor.' }; })
      .finally(function () { carregando(false); });
  }

  // ------------------------------------------------------------ SVG

  var NS = 'http://www.w3.org/2000/svg';
  function svgEl(tag, attrs) {
    var e = document.createElementNS(NS, tag);
    Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, String(attrs[k])); });
    return e;
  }
  function dica(pai, texto) {
    var t = document.createElementNS(NS, 'title');
    t.textContent = texto;
    pai.appendChild(t);
  }

  /** Retângulo com cantos arredondados só de um lado (ponta da barra). */
  function barraPath(x, y, l, a, r, lado) {
    if (l <= 0) { return ''; }
    r = Math.min(r, l, a / 2);
    if (lado === 'direita') {
      return 'M' + x + ',' + y + ' H' + (x + l - r) + ' a' + r + ',' + r + ' 0 0 1 ' + r + ',' + r +
             ' V' + (y + a - r) + ' a' + r + ',' + r + ' 0 0 1 ' + (-r) + ',' + r + ' H' + x + ' Z';
    }
    if (lado === 'esquerda') {
      return 'M' + (x + l) + ',' + y + ' H' + (x + r) + ' a' + r + ',' + r + ' 0 0 0 ' + (-r) + ',' + r +
             ' V' + (y + a - r) + ' a' + r + ',' + r + ' 0 0 0 ' + r + ',' + r + ' H' + (x + l) + ' Z';
    }
    if (lado === 'topo') {
      return 'M' + x + ',' + (y + a) + ' V' + (y + r) + ' a' + r + ',' + r + ' 0 0 1 ' + r + ',' + (-r) +
             ' H' + (x + l - r) + ' a' + r + ',' + r + ' 0 0 1 ' + r + ',' + r + ' V' + (y + a) + ' Z';
    }
    return 'M' + x + ',' + y + ' h' + l + ' v' + a + ' h' + (-l) + ' Z';
  }

  /** Barras horizontais empilhadas: com estoque x sem estoque, por categoria. */
  function graficoCategoria(dados) {
    var alvo = $('gr-categoria');
    alvo.textContent = '';
    if (!dados.length) { alvo.appendChild(el('p', 'vazio', 'Nenhum produto cadastrado ainda.')); return; }

    var larguraRotulo = 150, direita = 46, alturaBarra = 22, espaco = 12, topo = 4;
    var largura = 640;
    var altura = topo + dados.length * (alturaBarra + espaco);
    var plot = largura - larguraRotulo - direita;
    var maximo = Math.max.apply(null, dados.map(function (d) { return d.com_estoque + d.sem_estoque; })) || 1;

    var svg = svgEl('svg', { viewBox: '0 0 ' + largura + ' ' + altura, role: 'img' });
    svg.setAttribute('aria-label', 'Produtos com e sem estoque, por categoria');

    dados.forEach(function (d, i) {
      var y = topo + i * (alturaBarra + espaco);
      var total = d.com_estoque + d.sem_estoque;

      var rot = svgEl('text', { x: larguraRotulo - 10, y: y + alturaBarra / 2 + 4, 'text-anchor': 'end', class: 'g-rotulo' });
      rot.textContent = d.categoria.length > 22 ? d.categoria.slice(0, 21) + '…' : d.categoria;
      dica(rot, d.categoria);
      svg.appendChild(rot);

      var lCom = (d.com_estoque / maximo) * plot;
      var lSem = (d.sem_estoque / maximo) * plot;
      var temDois = d.com_estoque > 0 && d.sem_estoque > 0;

      if (d.com_estoque > 0) {
        var p1 = svgEl('path', {
          d: barraPath(larguraRotulo, y, lCom, alturaBarra, 4, temDois ? 'esquerda' : 'ambos2'),
          fill: CORES.comEstoque
        });
        if (!temDois) {
          p1.setAttribute('d', barraPath(larguraRotulo, y, lCom, alturaBarra, 4, 'direita'));
        }
        dica(p1, d.categoria + ': ' + d.com_estoque + ' com estoque');
        svg.appendChild(p1);

        if (lCom > 26) {
          var v1 = svgEl('text', { x: larguraRotulo + 8, y: y + alturaBarra / 2 + 4, class: 'g-valor', fill: '#fff' });
          v1.textContent = d.com_estoque;
          svg.appendChild(v1);
        }
      }

      if (d.sem_estoque > 0) {
        // 2px de respiro entre os dois pedaços, para não virarem um bloco só.
        var x2 = larguraRotulo + lCom + (temDois ? 2 : 0);
        var p2 = svgEl('path', {
          d: barraPath(x2, y, Math.max(0, lSem - (temDois ? 2 : 0)), alturaBarra, 4, temDois ? 'direita' : 'direita'),
          fill: CORES.semEstoque
        });
        dica(p2, d.categoria + ': ' + d.sem_estoque + ' sem estoque');
        svg.appendChild(p2);

        if (lSem > 26) {
          var v2 = svgEl('text', { x: x2 + 8, y: y + alturaBarra / 2 + 4, class: 'g-valor', fill: '#fff' });
          v2.textContent = d.sem_estoque;
          svg.appendChild(v2);
        }
      }

      var tot = svgEl('text', { x: largura - direita + 8, y: y + alturaBarra / 2 + 4, class: 'g-rotulo' });
      tot.textContent = total;
      svg.appendChild(tot);
    });

    alvo.appendChild(svg);

    var leg = $('legenda-categoria');
    leg.textContent = '';
    [['Com estoque', CORES.comEstoque], ['Sem estoque', CORES.semEstoque]].forEach(function (par) {
      var s = el('span');
      var i = el('i');
      i.style.background = par[1];
      s.appendChild(i);
      s.appendChild(document.createTextNode(par[0]));
      leg.appendChild(s);
    });
  }

  /** Barras verticais: quantos lotes vencem em cada semana. */
  function graficoVencimento(semanas) {
    var alvo = $('gr-vencimento');
    alvo.textContent = '';
    if (!semanas.length) { alvo.appendChild(el('p', 'vazio', 'Sem dados.')); return; }

    var largura = 640, altura = 210, base = 160, topo = 20, esquerda = 20;
    var vao = (largura - esquerda * 2) / semanas.length;
    var larguraBarra = Math.min(70, vao - 18);
    var maximo = Math.max.apply(null, semanas.map(function (s) { return s.lotes; })) || 1;

    var svg = svgEl('svg', { viewBox: '0 0 ' + largura + ' ' + altura, role: 'img' });
    svg.setAttribute('aria-label', 'Lotes vencendo por semana');
    svg.appendChild(svgEl('line', { x1: esquerda, y1: base, x2: largura - esquerda, y2: base, class: 'g-eixo' }));

    semanas.forEach(function (s, i) {
      var x = esquerda + i * vao + (vao - larguraBarra) / 2;
      var a = s.lotes === 0 ? 0 : Math.max(4, (s.lotes / maximo) * (base - topo));
      var y = base - a;

      if (a > 0) {
        var p = svgEl('path', { d: barraPath(x, y, larguraBarra, a, 4, 'topo'), fill: CORES.comEstoque });
        dica(p, s.rotulo + ': ' + s.lotes + (s.lotes === 1 ? ' lote' : ' lotes'));
        svg.appendChild(p);
      }

      var v = svgEl('text', { x: x + larguraBarra / 2, y: y - 6, 'text-anchor': 'middle', class: 'g-valor' });
      v.textContent = s.lotes;
      svg.appendChild(v);

      var r1 = svgEl('text', { x: x + larguraBarra / 2, y: base + 16, 'text-anchor': 'middle', class: 'g-rotulo' });
      r1.textContent = s.curto;
      svg.appendChild(r1);

      var r2 = svgEl('text', { x: x + larguraBarra / 2, y: base + 30, 'text-anchor': 'middle', class: 'g-rotulo' });
      r2.textContent = s.rotulo;
      svg.appendChild(r2);
    });

    alvo.appendChild(svg);
  }

  // ---------------------------------------------------------- tabelas

  function tabela(colunas, linhas, montarLinha, vazio) {
    var caixa = el('div', 'rolagem');
    var temFiltro = colunas.some(function (c) { return c.filtro; });
    // Com filtro ativo a tabela precisa manter o cabeçalho mesmo sem linhas,
    // senão o filtro some junto e não dá para limpá-lo.
    if (!linhas.length && !temFiltro) {
      caixa.appendChild(el('p', 'vazio', vazio || 'Nada aqui.'));
      return caixa;
    }
    var t = el('table', 'tabela');
    var thead = el('thead');
    var tr = el('tr');
    colunas.forEach(function (c) {
      var th = c.filtro ? cabecalhoComFiltro(c) : el('th', c.classe || null, c.titulo);
      tr.appendChild(th);
    });
    thead.appendChild(tr);
    t.appendChild(thead);
    var tbody = el('tbody');
    linhas.forEach(function (l) { tbody.appendChild(montarLinha(l)); });
    if (!linhas.length) {
      var vz = el('tr');
      var cel = el('td', 'vazio', vazio || 'Nada aqui.');
      cel.colSpan = colunas.length;
      vz.appendChild(cel);
      tbody.appendChild(vz);
    }
    t.appendChild(tbody);
    caixa.appendChild(t);
    return caixa;
  }

  /**
   * Cabeçalho de coluna com filtro (clique em "Categoria ▾" e escolha).
   * c.filtro = { opcoes: [{valor, rotulo}], atual: valor|null, aoEscolher(valor) }
   */
  function cabecalhoComFiltro(c) {
    var f = c.filtro;
    var th = el('th', 'th-filtro');
    var ativo = f.atual !== null && f.atual !== undefined;
    var btn = el('button', 'btn-filtro' + (ativo ? ' ativo' : ''), c.titulo + ' ▾');
    btn.type = 'button';
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    var menu = el('div', 'menu-filtro');
    menu.hidden = true;
    menu.setAttribute('role', 'listbox');

    function fechar() {
      menu.hidden = true;
      btn.setAttribute('aria-expanded', 'false');
      document.removeEventListener('click', fora, true);
    }
    function fora(ev) { if (!th.contains(ev.target)) { fechar(); } }

    [{ valor: null, rotulo: 'Todas' }].concat(f.opcoes).forEach(function (o) {
      var marcado = (f.atual === undefined ? null : f.atual) === o.valor;
      var item = el('button', 'item-filtro' + (marcado ? ' marcado' : ''), (marcado ? '✓ ' : '') + o.rotulo);
      item.type = 'button';
      item.setAttribute('role', 'option');
      item.setAttribute('aria-selected', String(marcado));
      item.addEventListener('click', function () { fechar(); f.aoEscolher(o.valor); });
      menu.appendChild(item);
    });

    btn.addEventListener('click', function () {
      if (menu.hidden) {
        menu.hidden = false;
        btn.setAttribute('aria-expanded', 'true');
        document.addEventListener('click', fora, true);
      } else { fechar(); }
    });
    th.appendChild(btn);
    th.appendChild(menu);
    return th;
  }

  function td(texto, classe) { return el('td', classe || null, texto); }

  function marca(texto, classe) {
    var s = el('span', 'marca-tipo' + (classe ? ' ' + classe : ''), texto);
    return s;
  }

  var NOME_TIPO = {
    ENTRADA: 'Entrada', SAIDA: 'Saída', ESTOQUE_INICIAL: 'Estoque inicial',
    AJUSTE: 'Ajuste', DESCARTE_VENCIMENTO: 'Descarte'
  };

  // ----------------------------------------------------------- gaveta

  function abrirGaveta(titulo, campos, aoSalvar, rotuloBotao) {
    $('gaveta-titulo').textContent = titulo;
    var f = $('gaveta-form');
    f.textContent = '';

    campos.forEach(function (c) {
      if (c.tipo === 'checkbox') {
        var caixa = el('div', 'caixa-check');
        var inp = el('input');
        inp.type = 'checkbox';
        inp.id = 'c_' + c.nome;
        inp.name = c.nome;
        inp.checked = !!c.valor;
        var lab = el('label', null, c.rotulo);
        lab.setAttribute('for', inp.id);
        caixa.appendChild(inp);
        caixa.appendChild(lab);
        f.appendChild(caixa);
        if (c.ajuda) { f.appendChild(el('p', 'ajuda', c.ajuda)); }
        return;
      }

      var lab2 = el('label', null, c.rotulo);
      lab2.setAttribute('for', 'c_' + c.nome);
      f.appendChild(lab2);

      var campo;
      if (c.tipo === 'select') {
        campo = el('select');
        (c.opcoes || []).forEach(function (o) {
          var op = el('option', null, o.rotulo);
          op.value = o.valor;
          if (String(o.valor) === String(c.valor)) { op.selected = true; }
          campo.appendChild(op);
        });
      } else {
        campo = el('input');
        campo.type = c.tipo || 'text';
        if (c.valor !== undefined && c.valor !== null) { campo.value = c.valor; }
        if (c.placeholder) { campo.placeholder = c.placeholder; }
        if (c.min !== undefined) { campo.min = c.min; }
        if (c.inputmode) { campo.inputMode = c.inputmode; }
      }
      campo.id = 'c_' + c.nome;
      campo.name = c.nome;
      if (c.obrigatorio) { campo.required = true; }
      if (c.desabilitado) { campo.disabled = true; }
      f.appendChild(campo);
      if (c.ajuda) { f.appendChild(el('p', 'ajuda', c.ajuda)); }
    });

    var botao = el('button', 'botao-principal', rotuloBotao || 'Salvar');
    botao.type = 'submit';
    f.appendChild(botao);

    f.onsubmit = function (ev) {
      ev.preventDefault();
      var dados = {};
      campos.forEach(function (c) {
        var e = $('c_' + c.nome);
        if (!e) { return; }
        dados[c.nome] = c.tipo === 'checkbox' ? e.checked : e.value;
      });
      botao.disabled = true;
      Promise.resolve(aoSalvar(dados))
        .then(function () { fecharGaveta(); })
        .catch(function (e) { erro(e.erro || 'Não consegui salvar.'); })
        .finally(function () { botao.disabled = false; });
    };

    $('fundo-modal').hidden = false;
    $('gaveta').hidden = false;
  }

  function fecharGaveta() {
    $('gaveta').hidden = true;
    $('fundo-modal').hidden = true;
  }

  // ----------------------------------------------------------- painel

  function carregarPainel() {
    return api('../api/admin/painel.php').then(function (d) {
      var t = $('tiles');
      t.textContent = '';
      [
        { n: d.indicadores.produtos_ativos, r: 'Produtos ativos', c: '' },
        { n: d.indicadores.vencendo, r: 'Vencendo em ' + d.dias_alerta + ' dias', c: 'atencao' },
        { n: d.indicadores.vencidos, r: 'Lotes vencidos em estoque', c: 'grave' },
        { n: d.indicadores.sem_estoque, r: 'Produtos zerados', c: '' },
        { n: d.indicadores.abaixo_minimo, r: 'Abaixo do mínimo', c: 'atencao' },
        { n: d.indicadores.sem_minimo, r: 'Sem mínimo definido', c: '' }
      ].forEach(function (i) {
        var c = el('div', 'tile' + (i.c ? ' ' + i.c : ''));
        c.appendChild(el('div', 'numero', i.n));
        c.appendChild(el('div', 'rotulo', i.r));
        t.appendChild(c);
      });

      graficoCategoria(d.por_categoria);
      graficoVencimento(d.vencimentos);

      // Vencidos, com botão de baixa
      $('lista-vencidos').textContent = '';
      $('lista-vencidos').appendChild(tabela(
        [{ titulo: 'Produto' }, { titulo: 'Categoria' }, { titulo: 'Venceu em' },
         { titulo: 'Saldo', classe: 'num' }, { titulo: '', classe: 'acao-celula' }],
        d.lotes_vencidos,
        function (l) {
          var tr = el('tr');
          tr.appendChild(td(l.nome));
          tr.appendChild(td(l.categoria));
          tr.appendChild(td(dataBr(l.validade), 'venceu'));
          tr.appendChild(td(l.saldo + ' ' + l.unidade_sigla, 'num'));
          var cel = el('td', 'acao-celula');
          var b = el('button', 'botao-simples botao-perigo', 'Dar baixa');
          b.type = 'button';
          b.addEventListener('click', function () { abrirBaixa(l); });
          cel.appendChild(b);
          tr.appendChild(cel);
          return tr;
        },
        'Nenhum lote vencido em estoque.'
      ));

      $('lista-vencendo').textContent = '';
      $('lista-vencendo').appendChild(tabela(
        [{ titulo: 'Produto' }, { titulo: 'Categoria' }, { titulo: 'Vence em' }, { titulo: 'Saldo', classe: 'num' }],
        d.lotes_vencendo,
        function (l) {
          var tr = el('tr');
          tr.appendChild(td(l.nome));
          tr.appendChild(td(l.categoria));
          tr.appendChild(td(dataBr(l.validade)));
          tr.appendChild(td(l.saldo + ' ' + l.unidade_sigla, 'num'));
          return tr;
        },
        'Nada vencendo nos próximos ' + d.dias_alerta + ' dias.'
      ));

      $('lista-minimo').textContent = '';
      $('lista-minimo').appendChild(tabela(
        [{ titulo: 'Produto' }, { titulo: 'Categoria' }, { titulo: 'Disponível', classe: 'num' }, { titulo: 'Mínimo', classe: 'num' }],
        d.abaixo_minimo,
        function (l) {
          var tr = el('tr');
          tr.appendChild(td(l.nome));
          tr.appendChild(td(l.categoria));
          tr.appendChild(td(l.disponivel, 'num'));
          tr.appendChild(td(l.minimo, 'num'));
          return tr;
        },
        'Nenhum produto abaixo do mínimo. (' + d.indicadores.sem_minimo + ' ainda sem mínimo definido.)'
      ));
    });
  }

  function dataBr(iso) {
    if (!iso || iso.length !== 10) { return '-'; }
    var p = iso.split('-');
    return p[2] + '/' + p[1] + '/' + p[0];
  }

  function abrirBaixa(lote) {
    abrirGaveta(
      'Dar baixa em lote vencido',
      [
        { nome: 'produto', rotulo: 'Produto', valor: lote.nome, desabilitado: true },
        { nome: 'validade', rotulo: 'Venceu em', valor: dataBr(lote.validade), desabilitado: true },
        { nome: 'quantidade', rotulo: 'Quantidade a descartar (' + lote.unidade_sigla + ')',
          valor: lote.saldo, obrigatorio: true, inputmode: 'decimal',
          ajuda: 'O lote tem ' + lote.saldo + ' ' + lote.unidade_sigla + '. Dá para descartar só uma parte.' },
        { nome: 'observacao', rotulo: 'Motivo', placeholder: 'Ex.: jogado fora, mofado',
          ajuda: 'Fica gravado no histórico junto com o seu usuário.' }
      ],
      function (dados) {
        return api('../api/admin/descartar.php', {
          method: 'POST',
          corpo: {
            produto_id: lote.produto_id,
            lote_id: lote.lote_id,
            quantidade: dados.quantidade,
            observacao: dados.observacao,
            chave: uuid()
          }
        }).then(function (r) {
          ok('Baixa registrada: ' + r.movimentacao.quantidade + ' de ' + lote.nome + '.');
          return carregarPainel();
        });
      },
      'Confirmar baixa'
    );
  }

  // --------------------------------------------------------- produtos

  var cacheProdutos = null;

  function carregarProdutos() {
    return api('../api/admin/produtos.php').then(function (d) {
      cacheProdutos = d;
      S.produtos = d.produtos;
      desenharProdutos();
    });
  }

  function desenharProdutos() {
    var termo = ($('busca-produto').value || '').trim().toLowerCase();
    var lista = S.produtos.filter(function (p) {
      if (S.categoriaFiltro && p.categoria_id !== S.categoriaFiltro) { return false; }
      return termo === '' || p.nome.toLowerCase().indexOf(termo) !== -1 || p.codigo.indexOf(termo) !== -1;
    });

    var alvo = $('tabela-produtos');
    alvo.textContent = '';
    alvo.appendChild(tabela(
      [{ titulo: 'Código' }, { titulo: 'Produto' },
       { titulo: 'Categoria', filtro: {
           opcoes: (cacheProdutos.categorias || []).map(function (c) { return { valor: c.id, rotulo: c.nome }; }),
           atual: S.categoriaFiltro || null,
           aoEscolher: function (v) { S.categoriaFiltro = v; desenharProdutos(); }
         } },
       { titulo: 'Un.' },
       { titulo: 'Validade' }, { titulo: 'Disponível', classe: 'num' }, { titulo: 'Mínimo', classe: 'num' },
       { titulo: '', classe: 'acao-celula' }],
      lista,
      function (p) {
        var tr = el('tr');
        tr.appendChild(td(p.codigo));
        var cel = el('td');
        cel.appendChild(document.createTextNode(p.nome));
        if (!p.ativo) { cel.appendChild(el('span', 'inativo', ' (inativo)')); }
        if (p.vencido_mil > 0) { cel.appendChild(el('span', 'venceu', '  ' + p.vencido + ' vencido')); }
        tr.appendChild(cel);
        tr.appendChild(td(p.categoria));
        tr.appendChild(td(p.unidade_sigla));
        tr.appendChild(td(p.controla_validade ? 'Sim' : 'Não'));
        tr.appendChild(td(p.disponivel, 'num'));
        tr.appendChild(td(p.estoque_minimo === null ? '—' : p.estoque_minimo, 'num'));
        var ca = el('td', 'acao-celula');
        var b = el('button', 'botao-simples', 'Editar');
        b.type = 'button';
        b.addEventListener('click', function () { abrirProduto(p); });
        ca.appendChild(b);
        var ba = el('button', 'botao-simples', 'Ajustar');
        ba.type = 'button';
        ba.addEventListener('click', function () { abrirAjuste(p); });
        ca.appendChild(ba);
        var be = el('button', 'botao-simples', 'Nova entrada');
        be.type = 'button';
        be.addEventListener('click', function () { abrirNovaEntrada(p); });
        ca.appendChild(be);
        tr.appendChild(ca);
        return tr;
      },
      'Nenhum produto. Clique em "Novo produto" para começar.'
    ));
  }

  /**
   * Corrigir saldo de um lote. Não existe campo de quantidade editável: isto
   * sempre grava uma movimentação de AJUSTE (positiva acrescenta, negativa
   * retira), com motivo obrigatório, do mesmo jeito que entrada e saída.
   */
  function abrirAjuste(p) {
    api('../api/admin/lotes.php?produto_id=' + p.id).then(function (d) {
      var lotes = (d.lotes || []).concat(d.lotes_vencidos || []);
      if (lotes.length === 0) {
        abrirNovaEntrada(p);
        return;
      }

      var opcoes = lotes.map(function (l) {
        var rotulo = (l.validade ? 'Vence ' + dataBr(l.validade) : 'Sem validade')
          + ' — saldo atual ' + l.saldo + ' ' + p.unidade_sigla;
        return { valor: l.lote_id, rotulo: rotulo };
      });

      abrirGaveta(
        'Ajustar estoque — ' + p.nome,
        [
          { nome: 'lote_id', rotulo: 'Lote', tipo: 'select', opcoes: opcoes },
          { nome: 'quantidade', rotulo: 'Ajuste (' + p.unidade_sigla + ')', obrigatorio: true, inputmode: 'decimal',
            placeholder: p.unidade_sigla === 'UN' ? 'Ex.: 3 ou -3' : 'Ex.: 2,5 ou -2,5',
            ajuda: 'Positivo acrescenta, negativo retira do lote escolhido acima. Vira uma movimentação de Ajuste no histórico — o saldo nunca é sobrescrito direto.' },
          { nome: 'observacao', rotulo: 'Motivo do ajuste', obrigatorio: true,
            placeholder: 'Ex.: contagem física da conferência de hoje',
            ajuda: 'Obrigatório. Fica gravado no histórico junto com o seu usuário.' }
        ],
        function (dados) {
          return api('../api/admin/ajustar.php', {
            method: 'POST',
            corpo: {
              produto_id: p.id,
              lote_id: parseInt(dados.lote_id, 10),
              quantidade: dados.quantidade,
              observacao: dados.observacao,
              chave: uuid()
            }
          }).then(function (r) {
            ok('Ajuste registrado: ' + r.movimentacao.quantidade + ' em ' + p.nome + '.');
            return carregarProdutos();
          });
        },
        'Confirmar ajuste'
      );
    });
  }

  /**
   * Produto sem nenhum lote ainda: não dá para "ajustar" um lote que não
   * existe. Isto lança o primeiro, como Estoque inicial — mesma validação
   * de data que a tela do funcionário usa (recusa vencida, confirma se
   * longe demais), nunca um atalho sem checagem só por ser o painel.
   */
  /**
   * Lança uma entrada pelo painel — primeiro lote (sem nenhum ainda) ou
   * mais um lote num produto que já tem estoque, com validade igual ou
   * diferente dos outros. O tipo (Estoque inicial x Entrada) quem decide é
   * o servidor, pelo que já existe no banco na hora de gravar — o
   * navegador não escolhe isso. Mesma validação de data da tela do
   * funcionário: recusa vencida, confirma se longe demais.
   */
  function abrirNovaEntrada(p) {
    var chave = uuid();

    function enviar(dados, confirmado) {
      return api('../api/admin/entrada.php', {
        method: 'POST',
        corpo: {
          produto_id: p.id,
          quantidade: dados.quantidade,
          validade: p.controla_validade ? dados.validade : '',
          observacao: dados.observacao,
          chave: chave,
          confirmado: confirmado === true
        }
      });
    }

    var campos = [];
    if (p.controla_validade) {
      campos.push({ nome: 'validade', rotulo: 'Validade do lote', tipo: 'date', obrigatorio: true });
    }
    campos.push(
      { nome: 'quantidade', rotulo: 'Quantidade (' + p.unidade_sigla + ')', obrigatorio: true, inputmode: 'decimal' },
      { nome: 'observacao', rotulo: 'Observação (opcional)' }
    );

    abrirGaveta(
      'Nova entrada — ' + p.nome,
      campos,
      function (dados) {
        return enviar(dados, false).catch(function (e) {
          if (e.confirmar) {
            var confirma = window.confirm(
              e.erro + '\n\nData digitada: ' + (e.validade_br || dataBr(dados.validade)) + '\n\nEstá certa?'
            );
            if (confirma) { return enviar(dados, true); }
          }
          throw e;
        }).then(function (r) {
          ok('Entrada lançada: ' + r.movimentacao.quantidade + ' de ' + p.nome + '.');
          return carregarProdutos();
        });
      },
      'Lançar entrada'
    );
  }

  function abrirProduto(p) {
    var novo = !p;
    var categorias = (cacheProdutos.categorias || []).map(function (c) { return { valor: c.id, rotulo: c.nome }; });
    var unidades = (cacheProdutos.unidades || []).map(function (u) {
      return { valor: u.sigla, rotulo: u.sigla + (u.permite_decimal ? ' (aceita vírgula)' : ' (só inteiro)') };
    });

    var temEstoque = !novo && p.disponivel_mil !== 0;

    var campos = [
      { nome: 'codigo', rotulo: 'Código (6 dígitos)', valor: novo ? cacheProdutos.proximo_codigo : p.codigo,
        desabilitado: !novo, ajuda: novo ? 'Sugerido automaticamente. Pode trocar.' : 'O código não muda depois de criado.' },
      { nome: 'nome', rotulo: 'Nome', valor: novo ? '' : p.nome, obrigatorio: true },
      { nome: 'categoria_id', rotulo: 'Categoria', tipo: 'select', opcoes: categorias, valor: novo ? '' : p.categoria_id },
      { nome: 'categoria_nova', rotulo: 'Ou criar categoria nova', placeholder: 'Deixe vazio para usar a de cima' },
      { nome: 'unidade_sigla', rotulo: 'Unidade', tipo: 'select', opcoes: unidades, valor: novo ? 'UN' : p.unidade_sigla,
        desabilitado: temEstoque,
        ajuda: temEstoque ? 'Travada: o produto já tem estoque. Trocar UN por KG mudaria o histórico inteiro.' : 'Só KG aceita vírgula.' },
      { nome: 'controla_validade', rotulo: 'Pede data de vencimento na entrada', tipo: 'checkbox',
        valor: novo ? true : p.controla_validade,
        ajuda: 'Desmarque para itens sem validade, como sabão e detergente.' },
      { nome: 'validade_max_dias', rotulo: 'Prazo máximo plausível (dias)', tipo: 'number', min: 1,
        valor: novo ? '' : (p.validade_max_dias === null ? '' : p.validade_max_dias),
        ajuda: 'Se o funcionário digitar além disso, a tela pede confirmação. Ex.: 365 para laticínio. Vazio usa o padrão.' },
      { nome: 'estoque_minimo', rotulo: 'Estoque mínimo', inputmode: 'decimal',
        valor: novo ? '' : (p.estoque_minimo === null ? '' : p.estoque_minimo),
        ajuda: 'Vazio = sem alerta de mínimo.' }
    ];

    if (!novo) {
      campos.push({ nome: 'ativo', rotulo: 'Ativo', tipo: 'checkbox', valor: p.ativo,
        ajuda: 'Produto inativo some da tela do funcionário, mas continua no histórico.' });
    }

    abrirGaveta(novo ? 'Novo produto' : 'Editar produto', campos, function (dados) {
      var corpo = {
        nome: dados.nome,
        categoria_id: dados.categoria_id,
        categoria_nova: dados.categoria_nova,
        unidade_sigla: novo || !temEstoque ? dados.unidade_sigla : p.unidade_sigla,
        controla_validade: dados.controla_validade,
        validade_max_dias: dados.validade_max_dias,
        estoque_minimo: dados.estoque_minimo,
        ativo: novo ? true : dados.ativo
      };
      if (novo) { corpo.codigo = dados.codigo; } else { corpo.id = p.id; }

      return api('../api/admin/produtos.php', { method: 'POST', corpo: corpo }).then(function () {
        ok(novo ? 'Produto criado.' : 'Produto atualizado.');
        return carregarProdutos();
      });
    });
  }

  // ----------------------------------------------------- funcionários

  function carregarFuncionarios() {
    return api('../api/admin/funcionarios.php').then(function (d) {
      var alvo = $('tabela-funcionarios');
      alvo.textContent = '';
      alvo.appendChild(tabela(
        [{ titulo: 'Nome' }, { titulo: 'Situação' }, { titulo: 'Movimentações', classe: 'num' }, { titulo: '', classe: 'acao-celula' }],
        d.funcionarios,
        function (f) {
          var tr = el('tr');
          tr.appendChild(td(f.nome));
          var cs = el('td');
          cs.appendChild(marca(f.ativo ? 'Ativo' : 'Inativo', f.ativo ? 'ok' : 'falha'));
          tr.appendChild(cs);
          tr.appendChild(td(f.movimentacoes, 'num'));
          var ca = el('td', 'acao-celula');
          var b = el('button', 'botao-simples', 'Editar');
          b.type = 'button';
          b.addEventListener('click', function () { abrirFuncionario(f); });
          ca.appendChild(b);
          tr.appendChild(ca);
          return tr;
        },
        'Nenhum funcionário cadastrado. Sem isso ninguém consegue entrar no celular.'
      ));
    });
  }

  function abrirFuncionario(f) {
    var novo = !f;
    var campos = [
      { nome: 'nome', rotulo: 'Nome', valor: novo ? '' : f.nome, obrigatorio: true,
        ajuda: 'É o nome que aparece na tela de entrada do celular.' },
      { nome: 'pin', rotulo: novo ? 'PIN (4 a 8 dígitos)' : 'Novo PIN (deixe vazio para manter)',
        inputmode: 'numeric', obrigatorio: novo,
        ajuda: 'O PIN é guardado só como hash. Nem eu nem você conseguimos ler o PIN depois.' }
    ];
    if (!novo) {
      campos.push({ nome: 'ativo', rotulo: 'Ativo', tipo: 'checkbox', valor: f.ativo,
        ajuda: 'Funcionário nunca é apagado: inativo não entra mais, mas o histórico dele continua.' });
    }

    abrirGaveta(novo ? 'Novo funcionário' : 'Editar funcionário', campos, function (dados) {
      var corpo = { nome: dados.nome, pin: dados.pin, ativo: novo ? true : dados.ativo };
      if (!novo) { corpo.id = f.id; }
      return api('../api/admin/funcionarios.php', { method: 'POST', corpo: corpo }).then(function () {
        ok(novo ? 'Funcionário criado.' : 'Funcionário atualizado.');
        return carregarFuncionarios();
      });
    });
  }

  // -------------------------------------------------------- histórico

  function filtrosHistorico() {
    var f = $('filtros-historico');
    var p = new URLSearchParams();
    ['de', 'ate', 'funcionario_id', 'categoria_id', 'produto_id', 'tipo'].forEach(function (n) {
      var campo = f.elements[n];
      if (campo && campo.value) { p.set(n, campo.value); }
    });
    return p;
  }

  function carregarHistorico() {
    var p = filtrosHistorico();
    p.set('pagina', String(S.pagHist));

    return api('../api/admin/historico.php?' + p.toString()).then(function (d) {
      preencherSelect('funcionario_id', d.funcionarios, 'Todos');
      preencherSelect('categoria_id', d.categorias, 'Todas');

      var alvo = $('tabela-historico');
      alvo.textContent = '';
      alvo.appendChild(tabela(
        [{ titulo: '#' }, { titulo: 'Quando' }, { titulo: 'Tipo' }, { titulo: 'Produto' },
         { titulo: 'Quantidade', classe: 'num' }, { titulo: 'Lote vence' }, { titulo: 'Responsável' }, { titulo: 'Observação' }],
        d.linhas,
        function (l) {
          var tr = el('tr');
          tr.appendChild(td(l.id, 'num'));
          tr.appendChild(td(l.quando));
          var ct = el('td');
          var classe = l.tipo === 'SAIDA' ? 'saida' : (l.tipo === 'DESCARTE_VENCIMENTO' ? 'descarte' : '');
          ct.appendChild(marca(NOME_TIPO[l.tipo] || l.tipo, classe));
          tr.appendChild(ct);
          tr.appendChild(td(l.produto));
          tr.appendChild(td(l.quantidade, 'num'));
          tr.appendChild(td(l.validade || '—'));
          tr.appendChild(td(l.responsavel));
          tr.appendChild(td(l.observacao || (l.estorna_id ? 'corrige #' + l.estorna_id : '')));
          return tr;
        },
        'Nenhuma movimentação com esses filtros.'
      ));

      paginar('pag-historico', d, function (nova) { S.pagHist = nova; carregarHistorico(); });
    });
  }

  function preencherSelect(nome, itens, rotuloVazio) {
    var s = $('filtros-historico').elements[nome];
    if (!s || s.dataset.pronto === '1') { return; }
    s.dataset.pronto = '1';
    s.textContent = '';
    var vazio = el('option', null, rotuloVazio);
    vazio.value = '';
    s.appendChild(vazio);
    itens.forEach(function (i) {
      var o = el('option', null, i.nome);
      o.value = i.id;
      s.appendChild(o);
    });
  }

  function paginar(id, d, aoTrocar) {
    var alvo = $(id);
    alvo.textContent = '';
    if (d.paginas <= 1) {
      alvo.appendChild(el('span', null, d.total + (d.total === 1 ? ' registro' : ' registros')));
      return;
    }
    var ant = el('button', 'botao-simples', 'Anterior');
    ant.type = 'button';
    ant.disabled = d.pagina <= 1;
    ant.addEventListener('click', function () { aoTrocar(d.pagina - 1); });

    var prox = el('button', 'botao-simples', 'Próxima');
    prox.type = 'button';
    prox.disabled = d.pagina >= d.paginas;
    prox.addEventListener('click', function () { aoTrocar(d.pagina + 1); });

    alvo.appendChild(ant);
    alvo.appendChild(el('span', null, 'Página ' + d.pagina + ' de ' + d.paginas + '  ·  ' + d.total + ' registros'));
    alvo.appendChild(prox);
  }

  // ------------------------------------------------------------ logs

  function carregarLogs() {
    var p = new URLSearchParams();
    p.set('qual', S.log);
    p.set('pagina', String(S.pagLog));

    return api('../api/admin/logs.php?' + p.toString()).then(function (d) {
      var alvo = $('tabela-logs');
      alvo.textContent = '';

      if (S.log === 'admin') {
        alvo.appendChild(tabela(
          [{ titulo: '#' }, { titulo: 'Quando' }, { titulo: 'Usuário' }, { titulo: 'Ação' }, { titulo: 'Detalhes' }, { titulo: 'Aparelho' }],
          d.linhas,
          function (l) {
            var tr = el('tr');
            tr.appendChild(td(l.id, 'num'));
            tr.appendChild(td(l.quando));
            tr.appendChild(td(l.usuario));
            var ca = el('td');
            ca.appendChild(marca(l.acao));
            tr.appendChild(ca);
            tr.appendChild(td(l.detalhes || '—'));
            tr.appendChild(td(l.ip));
            return tr;
          },
          'Nenhuma ação registrada ainda.'
        ));
      } else {
        alvo.appendChild(tabela(
          [{ titulo: '#' }, { titulo: 'Quando' }, { titulo: 'Quem' }, { titulo: 'Tipo' }, { titulo: 'Resultado' }, { titulo: 'Aparelho' }],
          d.linhas,
          function (l) {
            var tr = el('tr');
            tr.appendChild(td(l.id, 'num'));
            tr.appendChild(td(l.quando));
            tr.appendChild(td(l.quem));
            tr.appendChild(td(l.papel === 'admin' ? 'Responsável' : 'Funcionário'));
            var cr = el('td');
            cr.appendChild(marca(l.sucesso ? 'Entrou' : 'Errou o PIN/senha', l.sucesso ? 'ok' : 'falha'));
            tr.appendChild(cr);
            tr.appendChild(td(l.ip));
            return tr;
          },
          'Nenhum acesso registrado ainda.'
        ));
      }

      paginar('pag-logs', d, function (nova) { S.pagLog = nova; carregarLogs(); });
    });
  }

  // ------------------------------------------------------------ abas

  var CARREGADORES = {
    painel: carregarPainel,
    produtos: carregarProdutos,
    funcionarios: carregarFuncionarios,
    historico: carregarHistorico,
    logs: carregarLogs
  };

  function irParaAba(nome) {
    S.aba = nome;
    ['painel', 'produtos', 'funcionarios', 'historico', 'logs'].forEach(function (a) {
      $('pg-' + a).hidden = (a !== nome);
    });
    Array.prototype.forEach.call($('abas').children, function (b) {
      b.setAttribute('aria-pressed', String(b.dataset.aba === nome));
    });
    CARREGADORES[nome]().catch(function (e) { erro(e.erro || 'Não consegui carregar.'); });
  }

  // ----------------------------------------------------------- login

  function mostrarLogin(precisaInstalar) {
    $('app').hidden = true;
    $('tela-login').hidden = false;
    $('aviso-instalar').hidden = !precisaInstalar;
    fecharGaveta();
  }

  function mostrarApp() {
    $('tela-login').hidden = true;
    $('app').hidden = false;
    $('quem').textContent = S.admin.usuario;
    irParaAba('painel');
  }

  // ---------------------------------------------------------- eventos

  function ligarEventos() {
    $('form-login').addEventListener('submit', function (ev) {
      ev.preventDefault();
      api('../api/admin/login.php', {
        method: 'POST',
        corpo: { usuario: $('usuario').value, senha: $('senha').value }
      }).then(function (d) {
        S.admin = d.admin;
        S.csrf = d.csrf;
        $('senha').value = '';
        mostrarApp();
      }).catch(function (e) { erro(e.erro || 'Não consegui entrar.'); });
    });

    $('btn-sair').addEventListener('click', function () {
      api('../api/admin/sair.php', { method: 'POST', corpo: {} })
        .catch(function () {})
        .then(function () { window.location.reload(); });
    });

    Array.prototype.forEach.call($('abas').children, function (b) {
      b.addEventListener('click', function () { irParaAba(b.dataset.aba); });
    });

    $('btn-novo-produto').addEventListener('click', function () { abrirProduto(null); });
    $('btn-imprimir-estoque').addEventListener('click', function () {
      var p = new URLSearchParams();
      if (S.categoriaFiltro) { p.set('categoria_id', S.categoriaFiltro); }
      var termo = ($('busca-produto').value || '').trim();
      if (termo) { p.set('busca', termo); }
      var qs = p.toString();
      window.open('relatorio_estoque.php' + (qs ? '?' + qs : ''), '_blank');
    });
    $('btn-novo-funcionario').addEventListener('click', function () { abrirFuncionario(null); });
    $('busca-produto').addEventListener('input', desenharProdutos);
    $('btn-fechar-gaveta').addEventListener('click', fecharGaveta);
    $('fundo-modal').addEventListener('click', fecharGaveta);

    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') { fecharGaveta(); }
    });

    $('filtros-historico').addEventListener('submit', function (ev) {
      ev.preventDefault();
      S.pagHist = 1;
      carregarHistorico().catch(function (e) { erro(e.erro || 'Não consegui filtrar.'); });
    });

    $('btn-exportar').addEventListener('click', function () {
      window.location.href = '../api/admin/exportar.php?' + filtrosHistorico().toString();
    });

    Array.prototype.forEach.call($('sub-abas-logs').children, function (b) {
      b.addEventListener('click', function () {
        S.log = b.dataset.log;
        S.pagLog = 1;
        Array.prototype.forEach.call($('sub-abas-logs').children, function (o) {
          o.setAttribute('aria-pressed', String(o === b));
        });
        carregarLogs().catch(function (e) { erro(e.erro || 'Não consegui carregar os logs.'); });
      });
    });
  }

  function iniciar() {
    ligarEventos();
    api('../api/admin/sessao.php').then(function (d) {
      S.csrf = d.csrf;
      if (d.logado) {
        S.admin = d.admin;
        mostrarApp();
      } else {
        mostrarLogin(d.precisa_instalar);
      }
    }).catch(function (e) { erro(e.erro || 'Não consegui falar com o servidor.'); });
  }

  document.addEventListener('DOMContentLoaded', iniciar);
})();
