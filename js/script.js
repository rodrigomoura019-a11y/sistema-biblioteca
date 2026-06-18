// ==========================================
//          INICIALIZAÇÃO DO SISTEMA
// ==========================================
/* Garante que o JS só rode após o HTML estar 100% carregado */
document.addEventListener("DOMContentLoaded", () => {
  iniciarScrollSpy();

  /* Inicia o motor de busca passando o ID de cada seção */
  configurarBusca("acervo");
  configurarBusca("leitores");
});

// ==========================================
//  NAVEGAÇÃO E MENU (Scroll Spy à prova de falhas)
// ==========================================
function iniciarScrollSpy() {
  const sections = document.querySelectorAll("section");
  const navLinks = document.querySelectorAll("nav ul li a");

  // Rastreador atrelado diretamente à rolagem real da janela
  window.addEventListener("scroll", () => {
    let currentId = "";

    sections.forEach((section) => {
      // Calcula a distância exata da seção até o topo da página (com uma margem de 150px de respiro)
      const sectionTop = section.offsetTop - 150;

      // Se a rolagem atual ultrapassou o topo da seção, ela é a ativa
      if (window.scrollY >= sectionTop) {
        currentId = section.getAttribute("id");
      }
    });

    // Regra de segurança: Se o usuário rolar até o limite absoluto do final da página,
    // força a última seção (Configurações) a ficar ativa, mesmo em monitores muito grandes.
    if (
      window.innerHeight + window.scrollY >=
      document.body.offsetHeight - 10
    ) {
      currentId = sections[sections.length - 1].getAttribute("id");
    }

    // Aplica o visual no Menu
    navLinks.forEach((link) => {
      link.classList.remove("ativo");
      if (link.getAttribute("href") === `#${currentId}`) {
        link.classList.add("ativo");
      }
    });
  });
}

// ==========================================
//  SISTEMA DE BUSCA (Filtro de Tabelas em Tempo Real)
// ==========================================
function configurarBusca(secaoId) {
  const inputBusca = document.querySelector(
    `#${secaoId} .ferramentas-busca input`,
  );
  // Captura as linhas da tabela geradas pelo PHP
  const linhasTabela = document.querySelectorAll(`#${secaoId} table tbody tr`);

  if (!inputBusca || linhasTabela.length === 0) return;

  inputBusca.addEventListener("input", function () {
    // Transforma em minúsculo, remove acentos e limpa espaços/pontuações
    const termoDigitado = this.value
      .toLowerCase()
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .replace(/[.\-\s()]/g, "");

    linhasTabela.forEach((linha) => {
      // Faz a mesma limpeza com o conteúdo de cada linha da tabela
      const textoDaLinha = linha.textContent
        .toLowerCase()
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .replace(/[.\-\s()]/g, "");

      if (textoDaLinha.includes(termoDigitado)) {
        linha.style.display = ""; // Mostra a linha
      } else {
        linha.style.display = "none"; // Esconde a linha
      }
    });
  });
}

// ==========================================
//        CONTROLE DO MODAL DE LEITORES
// ==========================================
function abrirModalLeitor(cpf, nome, email, telephone, status) {
  document.getElementById("edit_leitor_cpf").value = cpf;
  document.getElementById("edit_leitor_nome").value = nome;
  document.getElementById("edit_leitor_email").value = email;
  document.getElementById("edit_leitor_telefone").value = telephone;

  // Injeta o status na tela
  document.getElementById("edit_leitor_status").value = status;

  document.getElementById("modalLeitor").classList.remove("hidden");
}

function fecharModalLeitor() {
  document.getElementById("modalLeitor").classList.add("hidden");
}

// ==========================================
//         CONTROLE DO MODAL DE ACERVO
// ==========================================
/* Captura os dados da linha selecionada no acervo e injeta nos campos da janela flutuante */
function abrirModalAcervo(
  codigo,
  titulo,
  autor,
  editora,
  edicao,
  cdu,
  genero,
  publico,
  temas,
  chamada,
  status,
) {
  document.getElementById("edit_acervo_codigo").value = codigo;
  document.getElementById("edit_acervo_titulo").value = titulo;
  document.getElementById("edit_acervo_autor").value = autor;
  document.getElementById("edit_acervo_editora").value = editora;
  document.getElementById("edit_acervo_edicao").value = edicao;
  document.getElementById("edit_acervo_cdu").value = cdu;
  document.getElementById("edit_acervo_genero").value = genero;
  document.getElementById("edit_acervo_publico").value = publico;
  document.getElementById("edit_acervo_temas").value = temas;
  document.getElementById("edit_acervo_chamada").value = chamada;

  // Injeta o status na tela
  document.getElementById("edit_acervo_status").value = status;

  document.getElementById("modalAcervo").classList.remove("hidden");
}
/* Oculta a janela flutuante do acervo recolocando a classe utilitária hidden */
function fecharModalAcervo() {
  document.getElementById("modalAcervo").classList.add("hidden");
}

// ==========================================
//      CONTROLE DO MODAL DE QUITAÇÃO
// ==========================================
/* Captura os dados do exemplar extraviado e prepara a janela para reposição física */
function abrirModalQuitar(cpf, codAntigo, titulo, autor, editora, edicao) {
  document.getElementById("quitar_cpf").value = cpf;
  document.getElementById("quitar_codigo_antigo").value = codAntigo;

  // Preenche com cor visual de bloqueado (readonly) do CSS
  document.getElementById("quitar_titulo").value = titulo + " - " + autor;
  document.getElementById("quitar_editora").value = editora;
  document.getElementById("quitar_edicao").value = edicao;

  document.getElementById("modalQuitar").classList.remove("hidden");
}

// ==========================================
// FUNÇÃO AUXILIAR: GERENCIADOR DE MENSAGENS
// ==========================================
function mostrarMensagem(texto, tipo) {
  const divStatus = document.getElementById("resultadoStatus");
  if (!divStatus) return;

  divStatus.classList.remove("hidden");
  divStatus.textContent = texto;

  divStatus.style.backgroundColor = "";
  divStatus.style.color = "";
  divStatus.style.borderColor = "";

  if (tipo === "sucesso") {
    divStatus.style.backgroundColor = "hsl(150, 25%, 88%)";
    divStatus.style.color = "hsl(150, 40%, 20%)";
    divStatus.style.borderColor = "hsl(150, 30%, 75%)";
  } else if (tipo === "erro") {
    divStatus.style.backgroundColor = "hsl(0, 50%, 88%)";
    divStatus.style.color = "hsl(0, 60%, 30%)";
    divStatus.style.borderColor = "hsl(0, 40%, 75%)";
  } else {
    divStatus.style.backgroundColor = "hsl(36, 50%, 88%)";
    divStatus.style.color = "hsl(36, 60%, 30%)";
    divStatus.style.borderColor = "hsl(36, 40%, 75%)";
  }

  // Timer inteligente: Esconde a mensagem automaticamente após 5 segundos
  setTimeout(() => {
    divStatus.classList.add("hidden");
  }, 5000);
}
