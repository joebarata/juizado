<?php
if (!defined('ABSPATH')) exit;

global $wpdb;
$tabela = 'clientes';
$msg = '';
$msg_type = '';
$novoId = null;

/* --------- UTILIDADES --------- */
function v($arr, $k, $fallback = 'Desconhecido') {
    return (isset($arr[$k]) && trim((string)$arr[$k]) !== '') ? trim((string)$arr[$k]) : $fallback;
}

function onlyDigits($s) { return preg_replace('/\D+/', '', (string)$s); }

function cpfFormat($cpf) {
    $d = onlyDigits($cpf);
    return (strlen($d) === 11) ? substr($d,0,3).".".substr($d,3,3).".".substr($d,6,3)."-".substr($d,9,2) : $cpf;
}

/* --------- PROCESSAMENTO DE PDF (Ajustado para WP) --------- */
if (isset($_GET['pdf_tipo']) && isset($_GET['cli_id'])) {
    $id = intval($_GET['cli_id']);
    $c = $wpdb->get_row($wpdb->prepare("SELECT * FROM $tabela WHERE id = %d", $id), ARRAY_A);
    
    if ($c) {
        ob_clean(); // Limpa o buffer para o PDF não corromper
        // Aqui você deve incluir a sua função 'gerar_pdf' original que está no seu código
        // Como ela é longa, certifique-se de que ela está acessível aqui.
        include_once plugin_dir_path(__FILE__) . 'gerador-pdf-logic.php'; // Sugestão: isole a lógica do PDF num arquivo à parte ou cole a função aqui.
        exit;
    }
}

/* --------- SALVAR / ATUALIZAR / EXCLUIR --------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao'])) {
    $dados = $_POST;
    $id = isset($dados['id']) ? intval($dados['id']) : null;
    $cpf = onlyDigits($dados['cpf_cnpj']);

    // Mapeamento de campos para o banco
    $campos = [
        'nome' => sanitize_text_field($dados['nome']),
        'tipo' => sanitize_text_field($dados['tipo']),
        'cpf_cnpj' => $cpf,
        'rg' => v($dados, 'rg'),
        'cidade' => v($dados, 'cidade'),
        'uf' => v($dados, 'uf'),
        'cep' => v($dados, 'cep'),
        'rua' => v($dados, 'rua'),
        'bairro' => v($dados, 'bairro'),
        'numero' => v($dados, 'numero'),
        'profissao' => v($dados, 'profissao'),
        'email' => sanitize_email($dados['email']),
        'telefone' => v($dados, 'telefone'),
        'whatsapp' => v($dados, 'whatsapp'),
        'observacoes' => sanitize_textarea_field($dados['observacoes'])
    ];

    if ($dados['acao'] === 'salvar') {
        $wpdb->insert($tabela, $campos);
        $novoId = $wpdb->insert_id;
        $msg = "✅ Cliente salvo com sucesso!"; $msg_type = 'success';
    } elseif ($dados['acao'] === 'atualizar') {
        $wpdb->update($tabela, $campos, ['id' => $id]);
        $msg = "✏️ Cliente atualizado!"; $msg_type = 'success';
    }
}

if (isset($_GET['excluir'])) {
    $wpdb->delete($tabela, ['id' => intval($_GET['excluir'])]);
    $msg = "🗑️ Cliente excluído!"; $msg_type = 'error';
}

/* --------- DADOS PARA A LISTA --------- */
$clientes = $wpdb->get_results("SELECT * FROM $tabela ORDER BY id DESC", ARRAY_A);
$total_clientes = count($clientes);
?>

<link rel="stylesheet" href="https://unpkg.com/@picocss/pico@latest/css/pico.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    /* CSS Glassmorphism e Slides que você enviou */
    #wpcontent { background: #0a0a18 !important; padding-left: 0 !important; }
    .crm-wrapper { color: #e2e8f0; padding: 20px; font-family: 'Segoe UI', sans-serif; background: linear-gradient(135deg, #0a0a18 0%, #0f0f23 100%); min-height: 100vh; }
    .glass-card { background: rgba(26, 26, 46, 0.7); backdrop-filter: blur(10px); border: 1px solid #2d2d42; border-radius: 16px; padding: 1.5rem; margin-bottom: 1.5rem; }
    input, select, textarea { background: rgba(15, 15, 35, 0.5) !important; color: white !important; border: 1px solid #2d2d42 !important; }
    .slide-container { overflow: hidden; position: relative; }
    .slides { display: flex; transition: transform 0.5s cubic-bezier(0.4, 0, 0.2, 1); }
    .slide { min-width: 100%; padding: 1rem; box-sizing: border-box; }
    .btn-nav { background: #7c3aed; color: white; border: none; padding: 0.8rem 1.5rem; border-radius: 8px; cursor: pointer; font-weight: bold; }
    .progress-indicators { display: flex; justify-content: center; gap: 1rem; margin-bottom: 2rem; }
    .step-circle { width: 40px; height: 40px; border-radius: 50%; background: #2d2d42; display: flex; align-items: center; justify-content: center; font-weight: bold; }
    .step-circle.active { background: #7c3aed; box-shadow: 0 0 15px rgba(124,58,237,0.5); }
    .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1.2rem; }
    @media (max-width: 768px) { .grid-2 { grid-template-columns: 1fr; } }
</style>

<div class="crm-wrapper">
    <h1><i class="fas fa-users"></i> Gestão de Clientes</h1>

    <?php if ($msg): ?>
        <div class="glass-card" style="border-left: 5px solid <?= ($msg_type == 'success' ? '#10b981' : '#ef4444') ?>;">
            <?= $msg ?>
            <?php if ($novoId): ?>
                <div style="margin-top: 10px;">
                    <a href="admin.php?page=crm-clientes&pdf_tipo=procuracao&cli_id=<?= $novoId ?>" target="_blank" class="btn-nav" style="font-size: 12px; background: #3b82f6;">Gerar Procuração</a>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="glass-card">
        <div class="progress-indicators">
            <div class="step-circle active" id="dot1">1</div>
            <div class="step-circle" id="dot2">2</div>
            <div class="step-circle" id="dot3">3</div>
        </div>

        <form method="POST" id="formCliente">
            <input type="hidden" name="acao" value="salvar">
            <div class="slide-container">
                <div class="slides" id="crmSlides">
                    <div class="slide">
                        <h3><i class="fas fa-id-card"></i> Dados Pessoais</h3>
                        <div class="grid-2">
                            <div><label>Nome Completo</label><input type="text" name="nome" required></div>
                            <div><label>CPF/CNPJ</label><input type="text" name="cpf_cnpj" id="cli_cpf" required></div>
                            <div><label>Tipo</label><select name="tipo"><option value="PF">Pessoa Física</option><option value="PJ">Pessoa Jurídica</option></select></div>
                            <div><label>Profissão</label><input type="text" name="profissao"></div>
                        </div>
                    </div>
                    <div class="slide">
                        <h3><i class="fas fa-home"></i> Endereço</h3>
                        <div class="grid-2">
                            <div><label>CEP</label><input type="text" name="cep" id="cli_cep"></div>
                            <div><label>Cidade</label><input type="text" name="cidade"></div>
                            <div><label>Logradouro</label><input type="text" name="rua"></div>
                            <div><label>Bairro</label><input type="text" name="bairro"></div>
                        </div>
                    </div>
                    <div class="slide">
                        <h3><i class="fas fa-phone"></i> Contato</h3>
                        <div class="grid-2">
                            <div><label>Telefone</label><input type="text" name="telefone"></div>
                            <div><label>WhatsApp</label><input type="text" name="whatsapp"></div>
                            <div><label>E-mail</label><input type="email" name="email"></div>
                        </div>
                        <button type="submit" class="btn-nav" style="width:100%; margin-top:20px; background:#10b981;">Salvar Cliente</button>
                    </div>
                </div>
            </div>
            <div style="display:flex; justify-content: space-between; margin-top:20px;">
                <button type="button" class="btn-nav" onclick="moveSlide(-1)">Anterior</button>
                <button type="button" class="btn-nav" id="nextBtn" onclick="moveSlide(1)">Próximo</button>
            </div>
        </form>
    </div>

    <div class="glass-card">
        <input type="text" id="cliBusca" placeholder="Pesquisar cliente (Nome ou CPF)..." onkeyup="filtrarTabela()">
        <table style="width:100%;" id="tabelaClientes">
            <thead>
                <tr>
                    <th>Nome</th>
                    <th>CPF</th>
                    <th>Cidade</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($clientes as $c): ?>
                    <tr>
                        <td><?= esc_html($c['nome']) ?></td>
                        <td><?= cpfFormat($c['cpf_cnpj']) ?></td>
                        <td><?= esc_html($c['cidade']) ?></td>
                        <td>
                            <a href="admin.php?page=crm-clientes&excluir=<?= $c['id'] ?>" onclick="return confirm('Deseja excluir?')" style="color:#ef4444;"><i class="fas fa-trash"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
let current = 0;
function moveSlide(n) {
    const slides = document.getElementById('crmSlides');
    if (n === 1 && current < 2) current++;
    if (n === -1 && current > 0) current--;
    slides.style.transform = `translateX(-${current * 100}%)`;
    
    document.querySelectorAll('.step-circle').forEach((dot, i) => {
        dot.classList.toggle('active', i === current);
    });
    document.getElementById('nextBtn').style.display = (current === 2) ? 'none' : 'block';
}

function filtrarTabela() {
    let input = document.getElementById("cliBusca").value.toLowerCase();
    let rows = document.querySelectorAll("#tabelaClientes tbody tr");
    rows.forEach(row => {
        row.style.display = row.innerText.toLowerCase().includes(input) ? "" : "none";
    });
}

// Auto-CEP Logic
document.getElementById('cli_cep').addEventListener('blur', function() {
    let cep = this.value.replace(/\D/g, '');
    if (cep.length === 8) {
        fetch(`https://viacep.com.br/ws/${cep}/json/`).then(res => res.json()).then(data => {
            if (!data.erro) {
                document.querySelector('input[name="rua"]').value = data.logradouro;
                document.querySelector('input[name="bairro"]').value = data.bairro;
                document.querySelector('input[name="cidade"]').value = data.localidade;
                document.querySelector('input[name="uf"]').value = data.uf;
            }
        });
    }
});
</script>