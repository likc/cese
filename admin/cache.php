<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Atualizar Cache</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            padding: 20px;
        }
        .container {
            background: rgba(0,0,0,0.8);
            padding: 40px;
            border-radius: 15px;
            max-width: 600px;
            width: 100%;
            text-align: center;
        }
        h1 { margin-bottom: 10px; font-size: 2em; }
        p { margin-bottom: 30px; opacity: 0.8; }
        .btn {
            padding: 15px 40px;
            background: #e50914;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 18px;
            font-weight: 600;
            cursor: pointer;
            margin: 10px;
        }
        .btn:hover { background: #f40612; }
        .btn-secondary {
            background: #667eea;
        }
        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        .status {
            margin-top: 30px;
            padding: 20px;
            background: rgba(255,255,255,0.1);
            border-radius: 8px;
            display: none;
        }
        .status.show { display: block; }
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s linear infinite;
            margin-right: 10px;
        }
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        .options {
            margin-top: 20px;
            padding: 20px;
            background: rgba(255,255,255,0.05);
            border-radius: 8px;
        }
        .checkbox {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-top: 15px;
        }
        .checkbox input {
            width: 20px;
            height: 20px;
        }
        .warning {
            background: rgba(255, 193, 7, 0.2);
            border-left: 4px solid #ffc107;
            padding: 15px;
            margin-top: 20px;
            border-radius: 5px;
            text-align: left;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔄 Atualizar Cache</h1>
        <p>Popule o cache de filmes e séries pela primeira vez</p>
        
        <div class="options">
            <div class="checkbox">
                <input type="checkbox" id="fetchCovers">
                <label for="fetchCovers">🎨 Buscar covers do TMDB (adiciona 5-10 min)</label>
            </div>
            
            <div class="warning" style="margin-top: 15px; font-size: 14px;">
                <strong>⚠️ Sobre covers:</strong><br>
                Se você NÃO configurou a chave TMDB no cache_manager.php, deixe desmarcado.
            </div>
        </div>
        
        <button class="btn" onclick="updateCache()">🚀 Atualizar Agora</button>
        <a href="index.php"><button class="btn btn-secondary">← Voltar</button></a>
        
        <div class="status" id="status"></div>
    </div>
    
    <script>
        async function updateCache() {
            const btn = event.target;
            const status = document.getElementById('status');
            const fetchCovers = document.getElementById('fetchCovers').checked;
            
            btn.disabled = true;
            status.classList.add('show');
            status.innerHTML = '<div class="loading"></div> Atualizando cache... Aguarde 30-60 segundos';
            
            if (fetchCovers) {
                status.innerHTML = '<div class="loading"></div> Buscando filmes e covers do TMDB... Isso pode levar 5-15 minutos!';
            }
            
            try {
                const url = `cache_manager.php?action=update&type=all${fetchCovers ? '&fetch_covers=1' : ''}`;
                const res = await fetch(url);
                const data = await res.json();
                
                if (data.success) {
                    const movies = data.movies_count || 0;
                    const series = data.series_count || 0;
                    const covers = data.movies_with_covers || 0;
                    
                    let msg = `✅ <strong>Cache atualizado com sucesso!</strong><br><br>`;
                    msg += `🎬 Filmes: ${movies}<br>`;
                    msg += `📺 Séries: ${series}`;
                    
                    if (fetchCovers && covers > 0) {
                        msg += `<br>🎨 Covers encontrados: ${covers}`;
                    }
                    
                    msg += `<br><br>Agora você pode acessar o <a href="index.php" style="color: #ffc107;">catálogo principal</a>!`;
                    
                    status.innerHTML = msg;
                    btn.style.display = 'none';
                } else {
                    const errors = data.errors ? data.errors.join('<br>') : 'Erro desconhecido';
                    status.innerHTML = `❌ <strong>Erro:</strong><br>${errors}`;
                    btn.disabled = false;
                }
            } catch (err) {
                status.innerHTML = `❌ <strong>Erro:</strong><br>${err.message}`;
                btn.disabled = false;
            }
        }
    </script>
</body>
</html>