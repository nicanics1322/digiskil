</main>
    </div>
</div>
<button type="button" id="digiskilInstallButton" hidden>Install DigiSkil</button>
<div id="digiskilInstallHelp" hidden role="status"><strong>Install on your phone</strong>Android: tap the browser menu, then “Install app” or “Add to Home screen”. iPhone: tap Share, then “Add to Home Screen”.</div>
<script src="../assets/js/pwa.js?v=<?php echo filemtime('../assets/js/pwa.js'); ?>"></script>
<script>
(function () {
    var toggle = document.getElementById('learnerMenuToggle');
    var sidebar = document.getElementById('learnerSidebar');
    if (toggle && sidebar) {
        toggle.addEventListener('click', function () {
            sidebar.classList.toggle('open');
        });
    }
})();
</script>
