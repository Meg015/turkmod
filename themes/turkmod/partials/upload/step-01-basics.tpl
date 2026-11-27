<section class="ui-panel upload-wizard-panel is-active" data-step="1">
<div class="upload-step-eyebrow">1. Adım</div>
<h2 class="upload-step-title">Temel Bilgiler</h2>
<p class="upload-step-copy">{if upload.is_edit}Mod başlığını ve kategorisini güncelleyin.{else}Mod başlığını net yazın ve içeriğin görüneceği kategoriyi seçin.{/if}</p>
<div class="row mb-4">
<div class="col-md-8 mb-3 mb-md-0">
<label class="form-label">Mod Başlığı <span class="text-danger">*</span></label>
<input type="text" name="title" class="ui-admin-form-control" required minlength="{upload.min_title_length}" maxlength="{upload.max_title_length}" value="{upload.title_value}" placeholder="Modunuzu anlatan bir başlık yazın...">
<div class="upload-field-rules"><span><i class="bi bi-type" aria-hidden="true"></i> {upload.min_title_length}-{upload.max_title_length} karakter</span>{if upload.block_duplicate_titles}<span><i class="bi bi-shield-check" aria-hidden="true"></i> Aynı başlık tekrar edilemez</span>{/if}</div>
<div class="upload-live-hint" data-live-hint="title" aria-live="polite"></div>
</div>
<div class="col-md-4">
<label class="form-label" for="upload-category">Kategori <span class="text-danger">*</span></label>
<div class="upload-category-control">
<i class="bi bi-folder2-open upload-category-icon" aria-hidden="true"></i>
<select id="upload-category" name="category_id" class="form-select" aria-describedby="upload-category-help" required>
{if upload.is_create}<option value="" disabled selected>Bir kategori seçin</option>{/if}
{loop upload.categories}<option value="{item.id}"{if item.disabled} disabled{/if}{if item.selected} selected{/if}>{item.label}</option>{/loop}
</select>
</div>
<details class="upload-category-help">
<summary id="upload-category-help">Hangi kategorileri seçebilirim?</summary>
<p>{if upload.is_edit}Mevcut kategoriyi koruyabilir veya alt kategorisi olmayan bir kategori seçebilirsin.{else}Oyunun alt kategorileri varsa uygun olanı seç. Alt kategorisi yoksa oyun kategorisini doğrudan seçebilirsin.{/if}</p>
</details>
</div>
</div>
</section>
