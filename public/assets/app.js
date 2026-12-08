document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('form[onsubmit]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      const handler = form.getAttribute('onsubmit');
      if (handler && handler.includes('confirm(') && !window.confirm('Lanjutkan tindakan ini?')) {
        event.preventDefault();
      }
    });
  });
});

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
