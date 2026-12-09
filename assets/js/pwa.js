(function () {
  'use strict';

  var deferredPrompt = null;
  var installButton = document.getElementById('digiskilInstallButton');
  var installHelp = document.getElementById('digiskilInstallHelp');
  var installerScript = document.currentScript;

  function setInstallVisible(visible) {
    if (installButton) installButton.hidden = !visible;
  }

  if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', function () {
      var workerUrl = installerScript
        ? new URL('../../sw.php?i=1', installerScript.src).href
        : new URL('sw.php?i=1', location.href).href;
      navigator.serviceWorker.register(workerUrl).catch(function (error) {
        console.warn('DigiSkil offline app could not be registered:', error);
      });
    });
  }

  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    deferredPrompt = event;
    setInstallVisible(true);
  });

  if (installButton) {
    installButton.addEventListener('click', async function () {
      if (!deferredPrompt) {
        if (installHelp) installHelp.hidden = false;
        return;
      }
      deferredPrompt.prompt();
      await deferredPrompt.userChoice;
      deferredPrompt = null;
      setInstallVisible(false);
    });
  }

  window.addEventListener('appinstalled', function () {
    deferredPrompt = null;
    setInstallVisible(false);
  });
})();