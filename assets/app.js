function showPage(page){
  document.querySelectorAll('.subpage').forEach(el=>el.classList.toggle('show',el.id===page));
  document.querySelectorAll('.nav button').forEach(el=>el.classList.toggle('active',el.dataset.page===page));
  document.getElementById('page-title').textContent=({dashboard:'Dashboard',transactions:'Transaksi',installments:'Cicilan bulanan',savings:'Rencana tabungan',journal:'Jurnal harian',settings:'Pengaturan'})[page]||'Dashboard';
  window.scrollTo({top:0,behavior:'smooth'});
}

(function(){
  const KEY='ruangarus-theme';
  function applyTheme(theme){
    const mode=theme==='dark'?'dark':'light';
    document.documentElement.setAttribute('data-theme',mode);
    document.querySelectorAll('[data-theme-toggle]').forEach((button)=>{
      const label=mode==='dark'?'Aktifkan mode terang':'Aktifkan mode gelap';
      button.setAttribute('aria-label',label);
      button.setAttribute('title',label);
      button.setAttribute('aria-pressed',String(mode==='dark'));
    });
    const meta=document.querySelector('meta[name="theme-color"]');
    if(meta) meta.setAttribute('content',mode==='dark'?'#101c1b':'#f3ebdd');
  }
  let initial='light';
  try{
    const saved=localStorage.getItem(KEY);
    if(saved==='dark'||saved==='light') initial=saved;
    else if(window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches) initial='dark';
  }catch(error){}
  applyTheme(initial);
  document.addEventListener('DOMContentLoaded',()=>{
    document.querySelectorAll('[data-theme-toggle]').forEach((button)=>{
      button.addEventListener('click',()=>{
        const next=document.documentElement.getAttribute('data-theme')==='dark'?'light':'dark';
        applyTheme(next);
        try{localStorage.setItem(KEY,next);}catch(error){}
      });
    });
  });
})();
