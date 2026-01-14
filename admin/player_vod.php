<?php
require_once 'config.php';
if (!isLoggedIn()) { header('Location: index.php'); exit; }
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>VOD Player</title>
<script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Segoe UI',sans-serif;background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);color:#fff;min-height:100vh;padding:20px}
.container{max-width:1400px;margin:0 auto}
.header{display:flex;justify-content:space-between;align-items:center;margin-bottom:30px;background:rgba(255,255,255,0.1);backdrop-filter:blur(10px);padding:20px 30px;border-radius:15px}
.header-left h1{font-size:2em;margin-bottom:5px}
.btn-logout{background:rgba(239,68,68,0.8);color:#fff;border:none;padding:8px 20px;border-radius:8px;cursor:pointer;font-weight:600}
.content{display:grid;grid-template-columns:1fr 380px;gap:20px}
.player-section{background:rgba(0,0,0,0.4);backdrop-filter:blur(10px);padding:20px;border-radius:15px}
#videoPlayer{width:100%;border-radius:10px;background:#000;height:65vh}
.controls{margin-top:15px;display:flex;gap:10px}
.controls button{background:#a78bfa;color:#1f2937;border:none;padding:10px 20px;border-radius:8px;cursor:pointer;font-weight:600}
.info-box{background:rgba(0,0,0,0.3);padding:15px;border-radius:8px;margin-top:15px;font-size:0.9em}
.sidebar{background:rgba(255,255,255,0.1);backdrop-filter:blur(10px);padding:20px;border-radius:15px;max-height:85vh;overflow-y:auto}
.content-tabs{display:flex;gap:8px;margin-bottom:15px}
.content-tab{flex:1;padding:12px;background:rgba(0,0,0,0.3);border:none;border-radius:8px;color:rgba(255,255,255,0.7);cursor:pointer;font-weight:600}
.content-tab.active{background:rgba(167,139,250,0.5);color:#fff}
.cache-status{background:rgba(0,0,0,0.3);padding:10px;border-radius:8px;margin-bottom:15px;font-size:0.85em}
.cache-status.ready{color:#10b981}
.cache-status.error{color:#ef4444}
.search-box input{width:100%;padding:10px;border-radius:8px;border:none;background:rgba(0,0,0,0.3);color:#fff;font-size:14px;margin-bottom:15px}
.item{background:rgba(0,0,0,0.3);padding:12px;margin-bottom:8px;border-radius:8px;cursor:pointer;border-left:4px solid transparent}
.item:hover{background:rgba(167,139,250,0.3);border-left-color:#a78bfa}
.item.active{background:rgba(167,139,250,0.5);border-left-color:#10b981}
.back-btn{background:rgba(167,139,250,0.3);padding:10px 15px;margin-bottom:15px;border-radius:8px;cursor:pointer;display:none}
.back-btn.show{display:block}
.season-item,.episode-item{background:rgba(0,0,0,0.2);padding:10px;margin:5px 0;border-radius:6px;cursor:pointer}
.season-item:hover,.episode-item:hover{background:rgba(167,139,250,0.3)}
@media(max-width:968px){.content{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="container">
<div class="header">
<div class="header-left"><h1>🎬 VOD Player</h1><p>Filmes e Séries - ODINPLAY</p></div>
<a href="logout.php" style="text-decoration:none"><button class="btn-logout">Sair</button></a>
</div>
<div class="content">
<div class="player-section">
<video id="videoPlayer" controls preload="auto" crossorigin="anonymous"></video>
<div class="controls"><button onclick="updateCache()">🔄 Atualizar</button></div>
<div class="info-box">
<p><strong>📺:</strong> <span id="currentTitle">Nenhum</span></p>
<p><strong>▶️:</strong> <span id="status">Aguardando</span></p>
<p><strong>📊:</strong> <span id="buffer">-</span></p>
</div>
</div>
<div class="sidebar">
<h2>📚 Catálogo</h2>
<div class="cache-status" id="cacheStatus">⏳ Verificando...</div>
<div class="content-tabs">
<button class="content-tab active" onclick="switchTab('movies')">🎬 Filmes</button>
<button class="content-tab" onclick="switchTab('series')">📺 Séries</button>
<button class="content-tab" onclick="switchTab('live')">📡 Ao Vivo</button>
</div>
<div class="back-btn" id="backBtn" onclick="goBack()">← Voltar</div>
<div class="search-box"><input type="text" id="searchInput" placeholder="🔍 Buscar..." oninput="filterContent()"></div>
<div id="contentList">Carregando...</div>
</div>
</div>
</div>
<script>
const player=document.getElementById('videoPlayer');
let currentType='movies',allContent=[],filteredContent=[],currentSeries=null,currentView='list';
let hls=null; // Instância do HLS.js

window.onload=()=>checkCache();

async function checkCache(){
const s=document.getElementById('cacheStatus');
try{
const r=await fetch('cache_manager.php?action=status');
const d=await r.json();
if(d.movies.exists&&d.movies.count>0){
s.className='cache-status ready';
s.innerHTML=`✅ ${d.movies.count} filmes, ${d.series.count} séries`;
loadFromCache('movies');
}else{
s.innerHTML='⚠️ Cache vazio. Atualize.';
}
}catch(e){
s.className='cache-status error';
s.innerHTML='❌ Erro';
}
}

async function loadFromCache(type){
currentType=type;currentView='list';
document.getElementById('backBtn').classList.remove('show');
const l=document.getElementById('contentList');
l.innerHTML='<div style="padding:20px">Carregando...</div>';
try{
if(type==='live'){
const r=await fetch('proxy_hls.php?action=api&api_action=get_live_streams');
const d=await r.json();
if(d.error){l.innerHTML=`<div style="padding:20px;color:#ef4444">${d.error}</div>`;return}
allContent=Array.isArray(d)?d:[];
filteredContent=allContent;
}else{
const r=await fetch(`cache_manager.php?action=get&type=${type}`);
const d=await r.json();
if(d.error){l.innerHTML=`<div style="padding:20px;color:#ef4444">${d.error}</div>`;return}
allContent=d;filteredContent=d;
}
renderContent();
}catch(e){
l.innerHTML=`<div style="padding:20px;color:#ef4444">Erro: ${e.message}</div>`;
}
}

function renderContent(){
const l=document.getElementById('contentList');
if(filteredContent.length===0){l.innerHTML='<div style="padding:20px;text-align:center;opacity:0.6">Nenhum resultado</div>';return}
l.innerHTML=filteredContent.map(i=>{
const n=escapeHtml(i.name);
const y=i.year?` (${i.year})`:'';
let o;
if(currentType==='movies')o=`playMovie(${JSON.stringify(i)})`;
else if(currentType==='live')o=`playLive(${JSON.stringify(i)})`;
else o=`showSeasons(${JSON.stringify(i)})`;
return `<div class="item" onclick='${o}'>${n}${y}</div>`;
}).join('');
}

function filterContent(){
const q=document.getElementById('searchInput').value.toLowerCase();
filteredContent=allContent.filter(i=>i.name.toLowerCase().includes(q));
renderContent();
}

function switchTab(type){
document.querySelectorAll('.content-tab').forEach(t=>t.classList.remove('active'));
event.currentTarget.classList.add('active');
document.getElementById('searchInput').value='';
loadFromCache(type);
}

async function showSeasons(series){
currentSeries=series;currentView='seasons';
document.getElementById('backBtn').classList.add('show');
document.getElementById('searchInput').value='';
const l=document.getElementById('contentList');
l.innerHTML='<div style="padding:20px">Carregando temporadas...</div>';
try{
const r=await fetch(`proxy_hls.php?action=series_info&id=${series.id}`);
const d=await r.json();
if(d.error){l.innerHTML=`<div style="padding:20px;color:#ef4444">${d.error}</div>`;return}
const s=d.episodes||{};
const sn=Object.keys(s).sort((a,b)=>parseInt(a)-parseInt(b));
l.innerHTML=`<div style="margin-bottom:20px;padding:15px;background:rgba(0,0,0,0.3);border-radius:8px"><h3 style="margin-bottom:5px">${escapeHtml(series.name)}</h3><p style="opacity:0.7;font-size:0.9em">${sn.length} temporadas</p></div>${sn.map(n=>`<div class="season-item" onclick='showEpisodes(${n},${JSON.stringify(s[n])})'>📁 Temporada ${n} - ${s[n].length} episódios</div>`).join('')}`;
}catch(e){
l.innerHTML=`<div style="padding:20px;color:#ef4444">Erro: ${e.message}</div>`;
}
}

function showEpisodes(sn,eps){
currentView='episodes';
const l=document.getElementById('contentList');
l.innerHTML=`<div style="margin-bottom:20px;padding:15px;background:rgba(0,0,0,0.3);border-radius:8px"><h3 style="margin-bottom:5px">${escapeHtml(currentSeries.name)}</h3><p style="opacity:0.7;font-size:0.9em">Temporada ${sn}</p></div>${eps.map(e=>`<div class="episode-item" onclick='playEpisode(${JSON.stringify(e)},${sn})'><strong>E${e.episode_num}</strong> - ${escapeHtml(e.title||'Episódio '+e.episode_num)}${e.info&&e.info.duration?`<br><small style="opacity:0.7">${e.info.duration}</small>`:''}</div>`).join('')}`;
}

function goBack(){
if(currentView==='episodes')showSeasons(currentSeries);
else if(currentView==='seasons')loadFromCache('series');
}

function playMovie(m){
document.querySelectorAll('.item').forEach(i=>i.classList.remove('active'));
event.currentTarget.classList.add('active');
document.getElementById('currentTitle').textContent=m.name;
document.getElementById('status').textContent='Carregando...';
loadVideo(`proxy_hls.php?action=movie&id=${m.id}`,m.name,false);
}

function playEpisode(e,sn){
const t=`${currentSeries.name} - T${sn}E${e.episode_num}`;
document.getElementById('currentTitle').textContent=t;
document.getElementById('status').textContent='Carregando...';
loadVideo(`proxy_hls.php?action=episode&id=${e.id}`,t,false);
}

function playLive(ch){
document.querySelectorAll('.item').forEach(i=>i.classList.remove('active'));
event.currentTarget.classList.add('active');
document.getElementById('currentTitle').textContent=ch.name;
document.getElementById('status').textContent='Carregando livestream...';
const id=ch.stream_id||ch.num;
loadVideo(`proxy_hls.php?action=stream&id=${id}`,ch.name,true);
}

function loadVideo(url,title,isLive){
// Limpa player anterior
player.pause();
player.removeAttribute('src');

// Destroi HLS.js anterior se existir
if(hls){
hls.destroy();
hls=null;
}

// Remove listeners antigos
player.removeEventListener('progress',updateBuffer);
player.removeEventListener('timeupdate',updateBuffer);
player.removeEventListener('waiting',showWaiting);
player.removeEventListener('playing',showPlaying);
player.removeEventListener('canplay',showCanPlay);
player.removeEventListener('error',showError);

// Adiciona listeners
player.addEventListener('progress',updateBuffer);
player.addEventListener('timeupdate',updateBuffer);
player.addEventListener('waiting',showWaiting);
player.addEventListener('playing',showPlaying);
player.addEventListener('canplay',showCanPlay);
player.addEventListener('error',showError);

console.log('Carregando:', title, 'Live:', isLive, 'URL:', url);

// Para livestreams, sempre usa HLS.js ou URL direta
if(isLive){
    // Usa URL direta do servidor (redirecionamento)
    if(Hls.isSupported()){
        hls=new Hls({
            debug:false,
            enableWorker:true,
            lowLatencyMode:true,
            backBufferLength:90
        });
        
        hls.loadSource(url);
        hls.attachMedia(player);
        
        hls.on(Hls.Events.MANIFEST_PARSED,()=>{
            console.log('HLS manifest carregado');
            player.play().then(()=>{
                document.getElementById('status').textContent='▶ Reproduzindo';
            }).catch(e=>{
                console.error('Erro ao reproduzir:',e);
                document.getElementById('status').textContent='❌ '+e.message;
            });
        });
        
        hls.on(Hls.Events.ERROR,(event,data)=>{
            console.error('HLS error:',data);
            if(data.fatal){
                switch(data.type){
                    case Hls.ErrorTypes.NETWORK_ERROR:
                        console.log('Erro de rede, tentando recuperar...');
                        document.getElementById('status').textContent='⚠️ Reconectando...';
                        hls.startLoad();
                        break;
                    case Hls.ErrorTypes.MEDIA_ERROR:
                        console.log('Erro de mídia, tentando recuperar...');
                        document.getElementById('status').textContent='⚠️ Recuperando...';
                        hls.recoverMediaError();
                        break;
                    default:
                        console.error('Erro fatal, destruindo HLS');
                        document.getElementById('status').textContent='❌ Erro fatal: '+data.type;
                        hls.destroy();
                        break;
                }
            }
        });
        
    }else if(player.canPlayType('application/vnd.apple.mpegurl')){
        // Safari nativo
        player.src=url;
        player.play().then(()=>{
            document.getElementById('status').textContent='▶ Reproduzindo';
        }).catch(e=>{
            console.error('Erro:',e);
            document.getElementById('status').textContent='❌ '+e.message;
        });
    }else{
        document.getElementById('status').textContent='❌ HLS não suportado';
    }
}else{
    // Para VOD (filmes/séries), usa player nativo
    player.src=url;
    player.play().then(()=>{
        console.log('Reproduzindo:',title);
        document.getElementById('status').textContent='▶ Reproduzindo';
    }).catch(e=>{
        console.error('Erro:',e);
        document.getElementById('status').textContent='❌ '+e.message;
    });
}
}

function showWaiting(){
document.getElementById('status').textContent='⏳ Buffering...';
}

function showPlaying(){
document.getElementById('status').textContent='▶ Reproduzindo';
}

function showCanPlay(){
document.getElementById('status').textContent='✔ Pronto';
}

function showError(e){
console.error('Player error:',e);
const msg=player.error?player.error.message:'Desconhecido';
document.getElementById('status').textContent='❌ '+msg;
}

function updateBuffer(){
const b=player.buffered;
if(b.length>0&&!isNaN(player.currentTime)&&!isNaN(b.end(b.length-1))){
const be=b.end(b.length-1);
const bl=be-player.currentTime;
if(bl>=0){
document.getElementById('buffer').textContent=bl.toFixed(1)+'s';
}else{
document.getElementById('buffer').textContent='0.0s';
}
}else{
document.getElementById('buffer').textContent='-';
}
}

async function updateCache(){
const s=document.getElementById('cacheStatus');
s.className='cache-status';
s.innerHTML='⏳ Atualizando... (30-60s)';
try{
const r=await fetch('cache_manager.php?action=update&type=all');
const d=await r.json();
if(d.success){
s.className='cache-status ready';
s.innerHTML=`✅ ${d.movies_count||0} filmes, ${d.series_count||0} séries`;
if(d.errors&&d.errors.length>0)s.innerHTML+='<br><small style="color:#fbbf24">⚠️ '+d.errors.join(', ')+'</small>';
loadFromCache(currentType);
}else{
s.className='cache-status error';
s.innerHTML='❌ '+(d.errors?d.errors.join('<br>'):'Erro');
}
}catch(e){
s.className='cache-status error';
s.innerHTML='❌ '+e.message;
}
}

function escapeHtml(t){
const d=document.createElement('div');
d.textContent=t;
return d.innerHTML;
}
</script>
</body>
</html>