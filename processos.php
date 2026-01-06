<?php
if (!defined('ABSPATH')) exit;

global $wpdb;
$tabela_pro = 'processos';
$tabela_cli = 'clientes';

/* --- LÓGICA DE PROCESSAMENTO (POST) --- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crm_pro_action'])) {
    $acao = $_POST['crm_pro_action'];
    
    // 1. Salvar ou Atualizar Processo
    if ($acao === 'save_pro') {
        $id = isset($_POST['id']) ? intval($_POST['id']) : null;
        $dados = [
            'numero_processo' => sanitize_text_field($_POST['numero_processo']),
            'cliente_id'      => intval($_POST['cliente_id']),
            'tribunal'        => sanitize_text_field($_POST['tribunal']),
            'status'          => sanitize_text_field($_POST['status']),
            'acao_judicial'   => sanitize_text_field($_POST['acao_judicial']),
            'observacoes'     => sanitize_textarea_field($_POST['observacoes'])
        ];

        if ($id) {
            $wpdb->update($tabela_pro, $dados, ['id' => $id]);
            $msg = "✅ Processo atualizado com sucesso!";
        } else {
            $wpdb->insert($tabela_pro, $dados);
            $msg = "✅ Novo processo registrado!";
        }
        echo "<script>alert('$msg'); window.location.href='admin.php?page=crm-processos';</script>";
        exit;
    }
}

/* --- EXCLUSÃO --- */
if (isset($_GET['del_pro'])) {
    $wpdb->delete($tabela_pro, ['id' => intval($_GET['del_pro'])]);
    echo "<script>alert('Processo removido do sistema.'); window.location.href='admin.php?page=crm-processos';</script>";
    exit;
}

/* --- BUSCA DE DADOS --- */
$processos = $wpdb->get_results("
    SELECT p.*, c.nome as cliente_nome 
    FROM $tabela_pro p 
    LEFT JOIN $tabela_cli c ON p.cliente_id = c.id 
    ORDER BY p.id DESC
", ARRAY_A);

$clientes = $wpdb->get_results("SELECT id, nome FROM $tabela_cli ORDER BY nome ASC", ARRAY_A);
?>

<link rel="stylesheet" href="https://unpkg.com/@picocss/pico@latest/css/pico.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    #wpcontent { background: #0a0a18 !important; padding-left: 0 !important; }
    .crm-wrapper { color: #e2e8f0; padding: 25px; font-family: 'Segoe UI', sans-serif; background: radial-gradient(circle at top right, #1a1a3a, #0a0a18); min-height: 100vh; }
    .glass-card { background: rgba(26, 26, 46, 0.7); backdrop-filter: blur(15px); border: 1px solid rgba(255,255,255,0.1); border-radius: 20px; padding: 2rem; margin-bottom: 2rem; }
    
    input, select, textarea { background: rgba(15, 15, 35, 0.8) !important; color: white !important; border: 1px solid #2d2d42 !important; border-radius: 10px !important; }
    .btn-main { background: #7c3aed; border: none; color: white; padding: 12px 25px; border-radius: 10px; cursor: pointer; font-weight: 600; transition: 0.3s; }
    .btn-main:hover { background: #8b5cf6; }

    table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
    th { color: #7c3aed; text-align: left; padding: 15px; background: rgba(124, 58, 237, 0.05); }
    td { padding: 15px; border-top: 1px solid #2d2d42; }

    .status-pill { padding: 4px 10px; border-radius: 20px; font-size: 0.7rem; font-weight: bold; text-transform: uppercase; }
    .status-ativo { background: rgba(16, 185, 129, 0.2); color: #10b981; }
    .status-suspenso { background: rgba(245, 158, 11, 0.2); color: #f59e0b; }

    .crm-modal { display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.8); z-index:9999; align-items:center; justify-content:center; }
    .modal-box { background:#1a1a2e; padding:30px; border-radius:20px; width:90%; max-width:600px; border:1px solid #2d2d42; }
</style>

<div class="crm-wrapper">
    <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
        <div>
            <h1><i class="fas fa-gavel" style="color:var(--primary)"></i> Gestão de Processos</h1>
            <p style="color: #94a3b8;">Acompanhe o andamento das causas judiciais.</p>
        </div>
        <button class="btn-main" onclick="openProModal()"><i class="fas fa-plus"></i> Novo Processo</button>
    </header>

    <div class="glass-card">
        <h3>Processos em Andamento</h3>
        <table>
            <thead>
                <tr>
                    <th>Nº Processo</th>
                    <th>Cliente</th>
                    <th>Tribunal</th>
                    <th>Status</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($processos as $p): ?>
                <tr>
                    <td><strong><?= esc_html($p['numero_processo']) ?></strong></td>
                    <td><?= esc_html($p['cliente_nome']) ?></td>
                    <td><?= esc_html($p['tribunal']) ?></td>
                    <td>
                        <span class="status-pill <?= $p['status'] === 'Ativo' ? 'status-ativo' : 'status-suspenso' ?>">
                            <?= esc_html($p['status']) ?>
                        </span>
                    </td>
                    <td>
                        <div style="display:flex; gap:10px;">
                            <i class="fas fa-edit" style="cursor:pointer" onclick="editPro(<?= htmlspecialchars(json_encode($p)) ?>)"></i>
                            <i class="fas fa-trash-alt" style="color:#ef4444; cursor:pointer" onclick="deletePro(<?= $p['id'] ?>)"></i>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($processos)): ?>
                    <tr><td colspan="5" style="text-align:center;">Nenhum processo cadastrado.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="mPro" class="crm-modal">
    <div class="modal-box">
        <h3 id="modalTitle">Novo Processo</h3>
        <form method="POST">
            <input type="hidden" name="crm_pro_action" value="save_pro">
            <input type="hidden" name="id" id="proId">
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div>
                    <label>Número do Processo</label>
                    <input type="text" name="numero_processo" id="proNumero" required placeholder="0000000-00.0000.0.00.0000">
                </div>
                <div>
                    <label>Cliente</label>
                    <select name="cliente_id" id="proCliente" required>
                        <option value="">Selecione...</option>
                        <?php foreach($clientes as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= esc_html($c['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label>Tribunal</label>
                    <input type="text" name="tribunal" id="proTribunal" placeholder="Ex: TJSP, TRF3">
                </div>
                <div>
                    <label>Status</label>
                    <select name="status" id="proStatus">
                        <option value="Ativo">Ativo</option>
                        <option value="Suspenso">Suspenso</option>
                        <option value="Arquivado">Arquivado</option>
                    </select>
                </div>
            </div>
            
            <label style="margin-top:10px;">Ação Judicial / Objeto</label>
            <input type="text" name="acao_judicial" id="proAcao" placeholder="Ex: Cobrança, Indenizatória">

            <label>Observações Internas</label>
            <textarea name="observacoes" id="proObs" rows="3"></textarea>

            <div style="margin-top:20px; display:flex; gap:10px;">
                <button type="submit" class="btn-main" style="flex:2;">Salvar Processo</button>
                <button type="button" class="btn-main" style="background:transparent; border:1px solid #2d2d42; flex:1;" onclick="closeProModal()">Cancelar</button>
            </div>
        </form>
    </div>
</div>

<script>
function openProModal() {
    document.getElementById('modalTitle').innerText = 'Novo Processo';
    document.getElementById('proId').value = '';
    document.getElementById('proNumero').value = '';
    document.getElementById('proCliente').value = '';
    document.getElementById('proTribunal').value = '';
    document.getElementById('proAcao').value = '';
    document.getElementById('proObs').value = '';
    document.getElementById('mPro').style.display = 'flex';
}

function editPro(data) {
    document.getElementById('modalTitle').innerText = 'Editar Processo';
    document.getElementById('proId').value = data.id;
    document.getElementById('proNumero').value = data.numero_processo;
    document.getElementById('proCliente').value = data.cliente_id;
    document.getElementById('proTribunal').value = data.tribunal;
    document.getElementById('proStatus').value = data.status;
    document.getElementById('proAcao').value = data.acao_judicial;
    document.getElementById('proObs').value = data.observacoes;
    document.getElementById('mPro').style.display = 'flex';
}

function closeProModal() { document.getElementById('mPro').style.display = 'none'; }

function deletePro(id) {
    if (confirm("Tem certeza que deseja excluir este processo? Todos os dados vinculados serão perdidos.")) {
        window.location.href = "admin.php?page=crm-processos&del_pro=" + id;
    }
}
</script>