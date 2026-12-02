(() => {
 'use strict';
 let inFlight=null,controller=null,leaving=false;
 function status(message){const node=document.querySelector('#systemNotifications [data-notification-status]');if(node)node.textContent=message;}
 function load(){
  if(inFlight||leaving||document.hidden)return inFlight;
  const bell=document.getElementById('systemNotifications');if(!bell)return Promise.resolve();
  controller=new AbortController();
  inFlight=(async()=>{
   try{
    const response=await fetch('notifications.php?mode=bell',{credentials:'same-origin',cache:'no-store',signal:controller.signal});
    if(!response.ok||!response.headers.get('content-type')?.includes('application/json'))throw new Error('Unavailable');
    const data=await response.json();if(typeof data.html!=='string'||leaving)return;
    const current=document.getElementById('systemNotifications');if(!current)return;
    // Keep open menus and their mark-read controls stable during ordinary polling.
    if(current.open&&!current.hasAttribute('data-notifications-pending'))return;
    const open=current.open;current.outerHTML=data.html;const updated=document.getElementById('systemNotifications');if(updated)updated.open=open;
   }catch(error){if(error.name!=='AbortError')status('Updates could not load. Refresh Notifications or open View All Notifications.');}
   finally{inFlight=null;controller=null;}
  })();return inFlight;
 }
 const initial=()=>setTimeout(load,150);
 if(document.readyState==='complete')initial();else window.addEventListener('load',initial,{once:true});
 document.addEventListener('toggle',event=>{if(event.target.id==='systemNotifications'&&event.target.open&&event.target.hasAttribute('data-notifications-pending'))load();},true);
 document.addEventListener('click',event=>{if(event.target.closest('[data-notifications-retry]'))load();});
 setInterval(()=>{const bell=document.getElementById('systemNotifications');if(bell&&!bell.open)load();},30000);
 window.addEventListener('pagehide',()=>{leaving=true;controller?.abort();});
 window.addEventListener('pageshow',()=>{leaving=false;});
})();
