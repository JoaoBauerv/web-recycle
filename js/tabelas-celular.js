/**
 * Tabelas em cartões no celular.
 *
 * Numa tela estreita cada linha vira um cartão, com o nome da coluna ao lado
 * do valor. Aqui só entram a classe e o data-rotulo (tirado do <thead>); quem
 * muda o desenho é o css/theme.css, abaixo de 768px. No computador nada muda.
 *
 * Sem o cabeçalho não há onde tocar para ordenar, então as tabelas do
 * DataTables ganham uma lista "Ordenar por", também só no celular.
 *
 * Uma tabela que precise continuar como tabela usa data-sem-cartoes.
 */
(function () {
    'use strict';

    var MINIMO_DE_COLUNAS = 3; // com menos que isso a tabela já cabe

    function textoDe(celula) {
        return celula.textContent.replace(/\s+/g, ' ').trim();
    }

    function preparar(tabela) {
        if (tabela.hasAttribute('data-sem-cartoes') || !tabela.tHead || !tabela.tHead.rows.length) {
            return;
        }

        var cabecalho = tabela.tHead.rows[tabela.tHead.rows.length - 1].cells;
        if (cabecalho.length < MINIMO_DE_COLUNAS) {
            return;
        }

        var rotulos = Array.prototype.map.call(cabecalho, textoDe);
        tabela.classList.add('tabela-cartoes');

        Array.prototype.forEach.call(tabela.rows, function (linha) {
            if (linha.parentNode === tabela.tHead) {
                return;
            }
            var coluna = 0;
            Array.prototype.forEach.call(linha.cells, function (celula) {
                var rotulo = rotulos[coluna] || '';
                if (celula.colSpan > 1) {
                    celula.classList.add('celula-larga');
                } else if (rotulo && rotulo !== 'Ações') {
                    celula.setAttribute('data-rotulo', rotulo);
                    if (coluna === 0) {
                        celula.classList.add('celula-titulo');
                    }
                }
                coluna += celula.colSpan;
            });
        });
    }

    function criarOrdenacao(api) {
        var tabela = api.table().node();
        var colunas = api.settings()[0].aoColumns;
        if (!tabela.classList.contains('tabela-cartoes')) {
            return;
        }

        var caixa = document.createElement('div');
        caixa.className = 'ordenar-celular';
        var rotulo = document.createElement('label');
        rotulo.className = 'form-label small text-muted mb-1';
        rotulo.textContent = 'Ordenar por';
        var lista = document.createElement('select');
        lista.className = 'form-select';
        lista.id = tabela.id + '_ordenar';
        rotulo.htmlFor = lista.id;

        colunas.forEach(function (coluna, i) {
            if (!coluna.bSortable) {
                return;
            }
            var nome = textoDe(coluna.nTh);
            lista.add(new Option(nome + ' (crescente)', i + ':asc'));
            lista.add(new Option(nome + ' (decrescente)', i + ':desc'));
        });

        function sincronizar() {
            var atual = api.order()[0];
            if (atual) {
                lista.value = atual[0] + ':' + atual[1];
            }
        }

        lista.addEventListener('change', function () {
            var partes = lista.value.split(':');
            api.order([[Number(partes[0]), partes[1]]]).draw();
        });
        jQuery(tabela).on('order.dt', sincronizar);
        sincronizar();

        caixa.appendChild(rotulo);
        caixa.appendChild(lista);
        tabela.parentNode.insertBefore(caixa, tabela);
    }

    // draw.dt: o DataTables cria as linhas de cada página só ao exibi-la.
    jQuery(document)
        .on('draw.dt', function (e) { preparar(e.target); })
        .on('init.dt', function (e) {
            preparar(e.target);
            criarOrdenacao(new jQuery.fn.dataTable.Api(e.target));
        });

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.content table.table').forEach(preparar);
    });
}());
