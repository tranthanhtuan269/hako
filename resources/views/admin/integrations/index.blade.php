@extends('layouts.admin')

@section('title', 'Integrations')

@section('content')
<h1>Integrations</h1>
<p class="form-hint" style="margin-bottom:1.25rem;">
    Configure Gemini AI and site import settings. Settings are stored in the database per site.
</p>

<form action="{{ route('admin.integrations.update') }}" method="POST">
    @csrf
    @method('PUT')

    <div class="integrations-section">
        <h2>Gemini AI</h2>
        <div class="form-group">
            <label for="gemini_api_key">Gemini API key</label>
            @if($geminiConfigured)
                <p class="form-hint" style="margin-bottom:.5rem;">Current key: <code>{{ $geminiMasked }}</code></p>
            @endif
            <input type="password" id="gemini_api_key" name="gemini_api_key" value="" maxlength="500" autocomplete="new-password" placeholder="{{ $geminiConfigured ? 'Leave blank to keep current key' : 'Paste API key' }}">
            <p class="form-hint">Used for AI blog generation on affiliate import.</p>
            @error('gemini_api_key')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        @if($geminiConfigured)
            <label class="form-check integrations-clear-key">
                <input type="hidden" name="clear_gemini_api_key" value="0">
                <input type="checkbox" name="clear_gemini_api_key" value="1">
                Remove saved Gemini API key
            </label>
        @endif
    </div>

    @php
        $blogApiSampleSlug = 'my-article-slug';
        $blogApiSampleId = 1;
        $blogApiSampleKey = 'YOUR_API_KEY';
        $blogApiJsonBody = json_encode([
            'title' => 'Store review & coupon guide',
            'slug' => 'store-review-guide',
            'content' => '<p>Article HTML…</p>',
            'excerpt' => 'Short excerpt',
            'featured_image_url' => 'https://cdn.example.com/hero.jpg',
            'category' => 'Guides',
            'tags' => ['coupons', 'deals'],
            'meta_title' => 'SEO title',
            'meta_description' => 'SEO description',
            'status' => 'published',
            'store_slug' => 'example-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $blogApiJsonUpdate = json_encode([
            'title' => 'Updated title',
            'status' => 'published',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    @endphp

    <div class="integrations-section integrations-section--blog-api">
        <div class="integrations-section__head">
            <h2>Blog API (n8n)</h2>
            <button type="button" class="btn btn-outline btn-sm integrations-help-btn" id="blog-api-help-open" aria-haspopup="dialog">
                Help
            </button>
        </div>
        <p class="form-hint" style="margin-bottom:.75rem;">
            Automate blog posts from n8n with header <code>X-API-Key</code>.
            The key is stored as a one-way hash — copy it before saving; it cannot be retrieved later.
        </p>
        @if($blogApiConfigured)
            <p class="form-hint" style="margin-bottom:.5rem;">Status: <strong>Configured</strong></p>
        @else
            <p class="form-hint" style="margin-bottom:.5rem;">Status: <strong>Not configured</strong> — API requests return 503 until a key is set.</p>
        @endif
        @if(filled($blogApiKeyPlain ?? null))
            <div class="alert alert-success" style="margin-bottom:1rem;">
                <strong>Key saved on last submit (copy if you still need it):</strong>
                <code style="display:block;margin-top:.5rem;word-break:break-all;">{{ $blogApiKeyPlain }}</code>
            </div>
        @endif
        <div class="form-group" id="blog-api-key-paste-wrap">
            <label for="blog_api_key">Blog API key</label>
            <input type="password" id="blog_api_key" name="blog_api_key" value="" maxlength="255" autocomplete="new-password" placeholder="{{ $blogApiConfigured ? 'Leave blank to keep current key' : 'Paste a 32+ character secret' }}">
            @error('blog_api_key')<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div class="blog-api-generated" id="blog-api-generated-wrap" hidden>
            <label for="blog_api_key_generated">Generated API key — select and copy, then Save</label>
            <div class="blog-api-generated__row">
                <input type="text" id="blog_api_key_generated" class="blog-api-generated__input" value="" readonly spellcheck="false" autocomplete="off">
                <button type="button" class="btn btn-outline btn-sm" id="blog-api-copy-key">Copy</button>
            </div>
            <p class="form-hint">This value is sent when you click <strong>Save settings</strong>. Store it in n8n before leaving this page.</p>
        </div>
        <label class="form-check integrations-clear-key">
            <input type="checkbox" id="blog-api-generate-toggle" value="1">
            Generate a new random API key
        </label>
        @if($blogApiConfigured)
            <label class="form-check integrations-clear-key">
                <input type="hidden" name="clear_blog_api_key" value="0">
                <input type="checkbox" name="clear_blog_api_key" value="1" id="blog-api-clear-toggle">
                Remove Blog API key
            </label>
        @endif
    </div>

    <div class="integrations-modal" id="blog-api-help-modal" hidden role="presentation">
        <div class="integrations-modal__backdrop" data-blog-api-help-close></div>
        <div class="integrations-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="blog-api-help-title">
            <div class="integrations-modal__header">
                <h3 id="blog-api-help-title">Blog API — Postman examples</h3>
                <button type="button" class="integrations-modal__close" data-blog-api-help-close aria-label="Close">&times;</button>
            </div>
            <div class="integrations-modal__body">
                <p class="form-hint">Base URL: <code>{{ $blogApiBaseUrl }}</code> — replace <code>{{ $blogApiSampleKey }}</code> with your key.</p>

                <div class="blog-api-sample">
                    <h4>1. GET — check slug exists</h4>
                    <pre class="blog-api-sample__pre" id="blog-api-sample-get"><code>GET {{ $blogApiBaseUrl }}/api/posts?slug={{ $blogApiSampleSlug }}
X-API-Key: {{ $blogApiSampleKey }}</code></pre>
                </div>

                <div class="blog-api-sample">
                    <h4>2. POST — create post</h4>
                    <pre class="blog-api-sample__pre" id="blog-api-sample-post"><code>POST {{ $blogApiBaseUrl }}/api/posts
Content-Type: application/json
X-API-Key: {{ $blogApiSampleKey }}

{{ $blogApiJsonBody }}</code></pre>
                </div>

                <div class="blog-api-sample">
                    <h4>3. PUT — update post</h4>
                    <pre class="blog-api-sample__pre" id="blog-api-sample-put"><code>PUT {{ $blogApiBaseUrl }}/api/posts/{{ $blogApiSampleId }}
Content-Type: application/json
X-API-Key: {{ $blogApiSampleKey }}

{{ $blogApiJsonUpdate }}</code></pre>
                </div>
            </div>
            <div class="integrations-modal__footer">
                <button type="button" class="btn btn-primary" data-blog-api-help-close>Close</button>
            </div>
        </div>
    </div>

    <div class="integrations-section">
        <h2>Affiliate Import</h2>
        <label class="form-check integrations-clear-key">
            <input type="hidden" name="import_allow_reimport_existing_stores" value="0">
            <input type="checkbox" name="import_allow_reimport_existing_stores" value="1" @checked(old('import_allow_reimport_existing_stores', $allowReimportExistingStores))>
            Allow re-importing existing stores
        </label>
        <p class="form-hint" style="margin-top:.5rem;">
            When enabled, importing the same merchant again updates the store, replaces offers, and refreshes the blog post.
            When disabled, the import button is blocked if that store already exists on your site.
        </p>
    </div>

    <div class="integrations-section">
        <h2>Coupon redirect flow</h2>
        <p class="form-hint" style="margin-bottom:.85rem;">
            Flow 1 keeps the coupon popup (destination opens when it closes).
            Flow 2/3 copy the code first, then open the merchant tab immediately — no coupon popup.
            On mobile, Flow 2/3 open the merchant right away (same-tab fallback if the browser blocks a new tab).
        </p>
        <div class="form-group coupon-redirect-options">
            @foreach($couponRedirectOptions as $value => $label)
                <label class="form-check integrations-clear-key">
                    <input
                        type="radio"
                        name="coupon_redirect_flow"
                        value="{{ $value }}"
                        @checked(old('coupon_redirect_flow', $couponRedirectFlow) === $value)
                    >
                    {{ $label }}
                </label>
            @endforeach
            @error('coupon_redirect_flow')<p class="form-error">{{ $message }}</p>@enderror
        </div>
    </div>

    <button type="submit" class="btn btn-primary">Save settings</button>
</form>
@endsection

@push('styles')
<style>
.integrations-section {
    background: #fff;
    border: 1px solid var(--border, #e5e7eb);
    border-radius: 8px;
    padding: 1.25rem;
    margin-bottom: 1.25rem;
}
.integrations-section h2 {
    margin: 0 0 1rem;
    font-size: 1.05rem;
}
.integrations-clear-key {
    display: flex;
    align-items: center;
    gap: .5rem;
    margin-top: .75rem;
    font-size: .92rem;
}
.coupon-redirect-options .integrations-clear-key {
    align-items: flex-start;
    margin-top: .55rem;
}
.coupon-redirect-options .integrations-clear-key input {
    margin-top: .2rem;
}
.integrations-section__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
    margin-bottom: 1rem;
}
.integrations-section__head h2 {
    margin: 0;
}
.integrations-help-btn {
    flex-shrink: 0;
}
.blog-api-generated {
    margin: .75rem 0 1rem;
    padding: .85rem 1rem;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    border-radius: 8px;
}
.blog-api-generated__row {
    display: flex;
    gap: .5rem;
    align-items: stretch;
    margin-top: .35rem;
}
.blog-api-generated__input {
    flex: 1;
    font-family: ui-monospace, monospace;
    font-size: .85rem;
    padding: .55rem .65rem;
    border: 1px solid #86efac;
    border-radius: 6px;
    background: #fff;
}
.integrations-modal[hidden] { display: none !important; }
.integrations-modal {
    position: fixed;
    inset: 0;
    z-index: 2000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem;
}
.integrations-modal__backdrop {
    position: absolute;
    inset: 0;
    background: rgba(15, 23, 42, .55);
}
.integrations-modal__dialog {
    position: relative;
    width: min(720px, 100%);
    max-height: min(90vh, 800px);
    overflow: hidden;
    display: flex;
    flex-direction: column;
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 24px 48px rgba(15, 23, 42, .2);
}
.integrations-modal__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 1rem 1.15rem;
    border-bottom: 1px solid var(--border, #e5e7eb);
}
.integrations-modal__header h3 {
    margin: 0;
    font-size: 1.05rem;
}
.integrations-modal__close {
    border: none;
    background: transparent;
    font-size: 1.5rem;
    line-height: 1;
    cursor: pointer;
    color: #64748b;
}
.integrations-modal__body {
    padding: 1rem 1.15rem;
    overflow-y: auto;
}
.integrations-modal__footer {
    padding: .85rem 1.15rem;
    border-top: 1px solid var(--border, #e5e7eb);
    text-align: right;
}
.blog-api-sample h4 {
    margin: 1rem 0 .35rem;
    font-size: .92rem;
}
.blog-api-sample:first-of-type h4 {
    margin-top: 0;
}
.blog-api-sample__pre {
    margin: 0;
    padding: .75rem .85rem;
    background: #0f172a;
    color: #e2e8f0;
    border-radius: 8px;
    font-size: .78rem;
    line-height: 1.45;
    overflow-x: auto;
    white-space: pre;
}
</style>
@endpush

@push('scripts')
<script>
(function () {
    const modal = document.getElementById('blog-api-help-modal');
    const openBtn = document.getElementById('blog-api-help-open');
    const pasteWrap = document.getElementById('blog-api-key-paste-wrap');
    const pasteInput = document.getElementById('blog_api_key');
    const genToggle = document.getElementById('blog-api-generate-toggle');
    const genWrap = document.getElementById('blog-api-generated-wrap');
    const genInput = document.getElementById('blog_api_key_generated');
    const copyBtn = document.getElementById('blog-api-copy-key');
    const clearToggle = document.getElementById('blog-api-clear-toggle');

    function randomApiKey() {
        const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        const bytes = new Uint8Array(48);
        crypto.getRandomValues(bytes);
        let key = '';
        for (let i = 0; i < 48; i++) {
            key += chars[bytes[i] % chars.length];
        }
        return key;
    }

    function setGenerateMode(on) {
        if (!genWrap || !pasteInput) return;
        if (on) {
            genInput.value = randomApiKey();
            pasteInput.removeAttribute('name');
            pasteInput.value = '';
            pasteInput.disabled = true;
            pasteWrap.hidden = true;
            genWrap.hidden = false;
            genInput.setAttribute('name', 'blog_api_key');
            genInput.focus();
            genInput.select();
        } else {
            genInput.removeAttribute('name');
            genInput.value = '';
            genWrap.hidden = true;
            pasteWrap.hidden = false;
            pasteInput.disabled = false;
            pasteInput.setAttribute('name', 'blog_api_key');
        }
    }

    genToggle?.addEventListener('change', function () {
        if (clearToggle) {
            clearToggle.checked = false;
        }
        setGenerateMode(genToggle.checked);
    });

    copyBtn?.addEventListener('click', function () {
        if (!genInput?.value) return;
        genInput.select();
        navigator.clipboard?.writeText(genInput.value).catch(function () {});
    });

    function openModal() {
        if (modal) {
            modal.hidden = false;
            document.body.style.overflow = 'hidden';
        }
    }

    function closeModal() {
        if (modal) {
            modal.hidden = true;
            document.body.style.overflow = '';
        }
    }

    openBtn?.addEventListener('click', openModal);
    document.querySelectorAll('[data-blog-api-help-close]').forEach(function (el) {
        el.addEventListener('click', closeModal);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal && !modal.hidden) {
            closeModal();
        }
    });
})();
</script>
@endpush
