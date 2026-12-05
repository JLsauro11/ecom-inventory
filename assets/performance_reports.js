document.addEventListener('DOMContentLoaded',()=>{
 const mode=document.querySelector('[data-perf-mode]'),period=document.querySelector('[data-perf-period]');
 mode?.addEventListener('change',()=>{const old=+period.value;period.replaceChildren();const count=mode.value==='monthly'?12:4;for(let i=1;i<=count;i++){const opt=new Option(mode.value==='monthly'?new Date(2026,i-1,1).toLocaleString('en',{month:'long'}):`Q${i}`,String(i));period.add(opt);}period.value=String(mode.value==='quarterly'?Math.ceil(old/3):Math.min(12,(old-1)*3+1));});
 const form=document.querySelector('[data-perf-planning]');if(!form)return;
 const selected=()=>Array.from(form.querySelectorAll('[data-perf-select]:checked'));
 form.querySelector('[data-perf-select-all]')?.addEventListener('change',e=>form.querySelectorAll('[data-perf-select]').forEach(c=>c.checked=e.target.checked));
 form.querySelector('[data-perf-fill]')?.addEventListener('click',()=>{const input=form.querySelector('[data-perf-bulk]');if(!input.value||!input.checkValidity()||!selected().length){alert('Enter a whole baseline and select products.');return;}selected().forEach(c=>c.closest('tr').querySelector('[data-perf-baseline]').value=input.value);});
 form.addEventListener('submit',e=>{const rows=selected();if(!rows.length){e.preventDefault();alert('Select the products to update.');return;}const details=rows.map(c=>{const tr=c.closest('tr');return `${tr.cells[1].innerText.replace(/\n/g,' ')}: baseline ${tr.querySelector('[data-perf-baseline]').value||'Not set'}`;}).join('\n');if(!confirm(`Save ${rows.length} selected products, effective ${form.elements.effective.value}?\n\n${details}\n\nConfirmed incoming and arrival dates from these rows will also be saved. No stock will change.`))e.preventDefault();});
});
