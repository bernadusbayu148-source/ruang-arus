function showPage(page){
  document.querySelectorAll('.subpage').forEach(el=>el.classList.toggle('show',el.id===page));
  document.querySelectorAll('.nav button').forEach(el=>el.classList.toggle('active',el.dataset.page===page));
  document.getElementById('page-title').textContent=({dashboard:'Dashboard',transactions:'Transaksi',installments:'Cicilan bulanan',savings:'Rencana tabungan',journal:'Jurnal harian',settings:'Pengaturan'})[page]||'Dashboard';
  window.scrollTo({top:0,behavior:'smooth'});
}
