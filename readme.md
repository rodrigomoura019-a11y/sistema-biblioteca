# Sistema de Gestão de Biblioteca Pública

Projeto de sistema web corporativo para gestão de bibliotecas, focado em regras de negócio reais, integridade de dados e arquitetura segura.

## 🚀 Tecnologias Utilizadas
* **Backend:** PHP 8 (PDO)
* **Banco de Dados:** MySQL (Relacional)
* **Frontend:** HTML5, CSS3 (Design System próprio) e Vanilla JavaScript (ES6+)

## ⚙️ Principais Funcionalidades e Arquitetura
* **Transações ACID:** Motor de empréstimo e devolução utilizando `beginTransaction` e `commit` para garantir a integridade patrimonial.
* **Máquina de Estados:** Status de exemplares e leitores dinâmicos, com fluxo isolado para "Extravio" e "Quitação de Dívida" via reposição física (Código de Barras imutável).
* **Penalidades Inteligentes:** Sistema pedagógico de suspensão em degraus e anistia automática (sem cobranças financeiras).
* **Conformidade com a LGPD:** Evento autônomo no banco de dados (`Event Scheduler`) para anonimização e inativação de cadastros sem movimentação há 5 anos.
* **Integridade Referencial:** Bloqueio de deleção (Hard Delete) de exemplares com histórico para preservar auditorias contábeis.

## 🛠️ Como rodar o projeto
1. Clone este repositório para a pasta `htdocs` do seu XAMPP.
2. Inicie o Apache e o MySQL.
3. Importe o arquivo `biblioteca_db.sql` no seu phpMyAdmin.
4. Acesse `http://localhost/nome-da-pasta` no seu navegador.'