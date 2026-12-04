(() => {
  const client=document.currentScript?.dataset.adClient;
  if(!/^ca-pub-[0-9]{10,20}$/.test(client||''))return;
  window.googlefc=window.googlefc||{};
  window.googlefc.callbackQueue=window.googlefc.callbackQueue||[];
  // Google's consent message (Privacy & messaging) loads with the ad script.
  document.querySelectorAll('[data-privacy-choices]').forEach(button=>button.addEventListener('click',()=>{
    window.googlefc.callbackQueue.push(()=>window.googlefc.showRevocationMessage());
  }));
  const units=document.querySelectorAll('ins.adsbygoogle');
  if(!units.length)return;
  window.adsbygoogle=window.adsbygoogle||[];
  units.forEach(()=>window.adsbygoogle.push({}));
  const script=document.createElement('script');
  script.async=true;script.crossOrigin='anonymous';
  script.src='https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client='+encodeURIComponent(client);
  document.head.append(script);
})();
