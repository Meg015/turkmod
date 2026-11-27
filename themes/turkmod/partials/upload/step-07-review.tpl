<section class="ui-panel upload-wizard-panel" data-step="7"{if upload.hide_inactive_panels} hidden{/if}>
<div class="upload-step-eyebrow">7. Adım</div>
<h2 class="upload-step-title">{upload.review_title}</h2>
<p class="upload-step-copy">{if upload.requires_review}Son kontrolden sonra içeriğiniz yönetim onayına iletilir.{else}{if upload.is_edit}Son kontrolden sonra değişikliklerini kaydet.{else}Son kontrolden sonra modunuzu gönderin.{/if}{/if}</p>
{if upload.is_edit}
{if upload.requires_review}<div class="public-alert-note ui-alert"><i class="bi bi-shield-check" aria-hidden="true"></i><div><strong>Revizyon onay akışı</strong><br>Kaydettiğinizde güncellemeniz yeniden onaya gönderilir.</div></div>{/if}
{else}
<div class="public-alert-note ui-alert"><i class="bi bi-shield-check" aria-hidden="true"></i><div><strong>Güvenli İçerik Politikası</strong><br>Telif haklarına ve site kurallarına uyun.</div></div>
{/if}
<div class="upload-review-list" aria-label="Gönderim öncesi hatırlatmalar">
{if upload.is_edit}<div><i class="bi bi-send-check" aria-hidden="true"></i><span>Bu işlem mevcut modunuzu günceller.</span></div>{/if}
<div><i class="bi bi-asterisk" aria-hidden="true"></i><span>Zorunlu alanları, kapak ve galeri kurallarını kontrol edin.</span></div>
<div><i class="bi bi-link-45deg" aria-hidden="true"></i><span>İndirme bağlantılarının çalıştığından emin olun.</span></div>
{if upload.block_duplicate_titles}<div><i class="bi bi-copy" aria-hidden="true"></i><span>Aynı başlıkla tekrar gönderim engellenir.</span></div>{/if}
</div>
{if upload.has_limits}
<div class="upload-limit-summary" aria-live="polite"><i class="bi bi-speedometer2" aria-hidden="true"></i><div><strong>Gönderim hakkı</strong>{loop upload.limit_rows}<span>{item.label}: {item.text}</span>{/loop}</div></div>
{/if}
{if upload.show_profile_followup}
<div class="upload-profile-followup"><i class="bi bi-person-lines-fill" aria-hidden="true"></i><div><strong>Gönderdiğin konuyu takip et</strong><span>{upload.notice}</span></div>{if upload.show_profile_button}<a href="{upload.profile_topics_url}" class="upload-profile-followup-link">Konularıma Git</a>{/if}</div>
{/if}
<div class="public-actions upload-final-actions"><button type="submit" class="btn-submit-mod"><i class="bi bi-send-check" aria-hidden="true"></i> {upload.submit_label}</button><a href="{upload.cancel_url}" class="btn-cancel-mod">İptal et</a></div>
</section>
