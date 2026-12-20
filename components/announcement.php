<?php
/**
 * FreshSupply - the announcement bar (holiday closure, new stock, a thank-you) set on Admin > Messages.
 * Needs includes/store.php. Shows nothing when there is no announcement. A customer can close it until the text changes.
 */
require_once BASEPATH . '/includes/announce.php';
$fsAnnouncement = fs_store_announcement();
if ($fsAnnouncement === '') return;
?>
<aside class="fs-announce" id="fsAnnounce" data-sig="<?= htmlspecialchars(md5($fsAnnouncement)) ?>" role="note">
  <span class="fs-announce-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11v3a1 1 0 0 0 1 1h2l8 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M18 9a4 4 0 0 1 0 6"/></svg></span>
  <p class="fs-announce-text"><?= nl2br(htmlspecialchars($fsAnnouncement)) ?></p>
  <button type="button" class="fs-announce-x" aria-label="Close this message" onclick="var a=document.getElementById('fsAnnounce');a.hidden=true;try{localStorage.setItem('fs_announce_closed',a.dataset.sig)}catch(e){}"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
</aside>
<script>try{var fa=document.getElementById('fsAnnounce');if(localStorage.getItem('fs_announce_closed')===fa.dataset.sig)fa.hidden=true;}catch(e){}</script>
