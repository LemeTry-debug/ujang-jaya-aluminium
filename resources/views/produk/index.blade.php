@extends('layouts.app')

@section('title', 'Produk Aluminium')

@section('content')

<div class="hero">
    <span class="hero-eyebrow">Sejak dipercaya oleh ratusan pelanggan</span>
    <h1>Aluminium Berkualitas untuk Setiap Kebutuhan Bangunan Anda</h1>
    <p>Pintu, jendela, partisi, hingga kanopi aluminium custom dengan bahan pilihan dan pengerjaan rapi. Pesan langsung dari toko online kami.</p>

    <div class="hero-stats">
        <div class="hero-stat">
            <strong id="heroTotalProduk">-</strong>
            <span>Produk Tersedia</span>
        </div>
        <div class="hero-stat">
            <strong>100%</strong>
            <span>Bahan Aluminium Asli</span>
        </div>
        <div class="hero-stat">
            <strong>QRIS</strong>
            <span>Pembayaran Instan</span>
        </div>
    </div>
</div>

<div class="search-wrapper">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
    <input type="text" id="search" class="search-box" placeholder="Cari produk aluminium, misal: pintu, jendela, kanopi...">
</div>

<div class="section-heading">
    <h2>Produk Pilihan</h2>
</div>

<div class="grid" id="produkGrid"></div>

<div id="emptyState" class="empty-state-box" style="display:none;">
    <div class="empty-icon">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
    </div>
    <h3>Produk tidak ditemukan</h3>
    <p>Coba gunakan kata kunci lain untuk pencarian Anda.</p>
</div>

<section class="ai-chat" aria-labelledby="aiChatTitle">
    <div class="ai-chat-heading">
        <span class="ai-chat-kicker">Bantuan pelanggan</span>
        <h2 id="aiChatTitle">Tanya AI tentang aluminium</h2>
        <p>Ajukan pertanyaan umum. Untuk harga, stok, dan ukuran pasti, konfirmasi ke admin.</p>
    </div>

    <form id="aiChatForm" class="ai-chat-form">
        @csrf
        <label for="aiQuestion">Pertanyaan</label>
        <textarea id="aiQuestion" name="pertanyaan" maxlength="500" rows="3" required placeholder="Contoh: Apa bedanya pintu aluminium dan jendela aluminium?"></textarea>
        <div class="ai-chat-actions">
            <span id="aiQuestionCount" class="ai-chat-count">0/500</span>
            <button id="aiChatSubmit" type="submit" disabled>
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                <span>Tanya</span>
            </button>
        </div>
    </form>

    <p id="aiChatError" class="ai-chat-error" role="alert" hidden></p>
    <div id="aiChatAnswer" class="ai-chat-answer" aria-live="polite" hidden>
        <span>Jawaban</span>
        <p id="aiChatAnswerText"></p>
        <div id="aiChatSources" class="ai-chat-sources" hidden></div>
        <div id="aiChatProducts" class="ai-chat-products" hidden></div>
    </div>
</section>

@endsection

@push('scripts')
<script>
const grid = document.getElementById("produkGrid");
const searchInput = document.getElementById("search");
let allProducts = [];

// ambil data dari Firestore
db.collection("product").orderBy("created_at", "desc")
.onSnapshot(snapshot => {
    allProducts = [];
    snapshot.forEach(doc => {
        allProducts.push({
            id: doc.id,
            ...doc.data()
        });
    });
    document.getElementById("heroTotalProduk").textContent = allProducts.length;
    renderProduk(allProducts);
});

function renderProduk(data) {
    grid.innerHTML = "";

    document.getElementById("emptyState").style.display = data.length === 0 ? "block" : "none";

    data.forEach(p => {
        grid.innerHTML += `
            <div class="card">
                <div class="card-media">
                    <img src="${p.gambar}" alt="${p.nama}" loading="lazy">
                </div>
                <div class="card-body">
                    <h3>${p.nama}</h3>
                    <p class="price">Rp ${Number(p.harga).toLocaleString('id-ID')}</p>
                    <a href="/produk/${p.id}" class="btn-detail">
                        Lihat Detail
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                </div>
            </div>
        `;
    });
}

// search
searchInput.addEventListener("keyup", function () {
    const keyword = this.value.toLowerCase();
    const filtered = allProducts.filter(p =>
        p.nama.toLowerCase().includes(keyword)
    );
    renderProduk(filtered);
});

(() => {
    const form = document.getElementById("aiChatForm");
    const question = document.getElementById("aiQuestion");
    const submit = document.getElementById("aiChatSubmit");
    const count = document.getElementById("aiQuestionCount");
    const error = document.getElementById("aiChatError");
    const answer = document.getElementById("aiChatAnswer");
    const answerText = document.getElementById("aiChatAnswerText");
    const answerSources = document.getElementById("aiChatSources");
    const productResults = document.getElementById("aiChatProducts");

    function findProductRecommendation(value) {
        const normalized = value.toLocaleLowerCase("id-ID");
        const asksCheapest = /\b(termurah|paling\s+murah|yang\s+(paling\s+)?murah|harga\s+(paling\s+)?rendah|produk\s+murah)\b/.test(normalized);
        const asksMostExpensive = /\b(termahal|paling\s+mahal|yang\s+(paling\s+)?mahal|harga\s+(paling\s+)?tinggi|produk\s+mahal)\b/.test(normalized);

        if (!asksCheapest && !asksMostExpensive) {
            return null;
        }

        const pricedProducts = allProducts.map((product) => {
            const rawPrice = product.harga;
            const directPrice = Number(rawPrice);
            const price = rawPrice === null || rawPrice === undefined || rawPrice === ""
                ? Number.NaN
                : Number.isFinite(directPrice)
                    ? directPrice
                    : Number(String(rawPrice).replace(/[^\d]/g, ""));

            return { product, price };
        }).filter(({ price }) => Number.isFinite(price));

        if (pricedProducts.length === 0) {
            return {
                message: "Harga produk belum tersedia di katalog saat ini.",
                products: [],
            };
        }

        const lowestPrice = Math.min(...pricedProducts.map(({ price }) => price));
        const highestPrice = Math.max(...pricedProducts.map(({ price }) => price));
        const selectedProducts = pricedProducts.filter(({ price }) =>
            (asksCheapest && price === lowestPrice) || (asksMostExpensive && price === highestPrice)
        );
        const products = selectedProducts.map(({ product, price }) => ({
            product,
            price,
            label: price === lowestPrice && price === highestPrice
                ? "Termurah dan termahal"
                : price === lowestPrice
                    ? "Produk termurah"
                    : "Produk termahal",
        }));

        let message = asksCheapest && asksMostExpensive
            ? "Ini produk termurah dan termahal yang tercatat di katalog:"
            : asksCheapest
                ? "Ini produk termurah yang tercatat di katalog:"
                : "Ini produk termahal yang tercatat di katalog:";

        if (lowestPrice === highestPrice) {
            message = "Harga produk di katalog sama, jadi produk berikut sekaligus yang termurah dan termahal:";
        }

        return { message, products };
    }

    function showRecommendedProducts(recommendation) {
        productResults.replaceChildren();
        productResults.hidden = recommendation.products.length === 0;

        recommendation.products.forEach(({ product, price, label }) => {
            const card = document.createElement("article");
            card.className = "ai-chat-product-card";

            if (product.gambar) {
                const image = document.createElement("img");
                image.src = product.gambar;
                image.alt = product.nama || "Produk aluminium";
                image.loading = "lazy";
                card.append(image);
            }

            const details = document.createElement("div");
            details.className = "ai-chat-product-details";

            const labelElement = document.createElement("span");
            labelElement.className = "ai-chat-product-label";
            labelElement.textContent = label;

            const name = document.createElement("h3");
            name.textContent = product.nama || "Produk aluminium";

            const productPrice = document.createElement("p");
            productPrice.className = "ai-chat-product-price";
            productPrice.textContent = `Rp ${price.toLocaleString("id-ID")}`;

            const link = document.createElement("a");
            link.href = `/produk/${encodeURIComponent(String(product.id))}`;
            link.textContent = "Lihat detail produk";

            details.append(labelElement, name, productPrice, link);
            card.append(details);
            productResults.append(card);
        });
    }

    question.addEventListener("input", () => {
        count.textContent = `${question.value.length}/500`;
        submit.disabled = question.value.trim().length === 0;
    });

    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.hidden = true;
        answer.hidden = true;
        answerSources.hidden = true;
        answerSources.replaceChildren();
        productResults.hidden = true;
        productResults.replaceChildren();
        submit.disabled = true;
        submit.querySelector("span").textContent = "Sedang berpikir...";

        try {
            const recommendation = findProductRecommendation(question.value);

            if (recommendation) {
                answerText.textContent = recommendation.message;
                showRecommendedProducts(recommendation);
                answer.hidden = false;
                return;
            }

            const response = await fetch("/api/tanya-rag", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json",
                    "X-CSRF-TOKEN": form.querySelector('[name="_token"]').value,
                },
                body: JSON.stringify({ pertanyaan: question.value.trim() }),
            });
            const data = await response.json().catch(() => ({}));

            if (!response.ok) {
                throw new Error(data.error || data.message || "Pertanyaan gagal diproses.");
            }

            answerText.textContent = data.jawaban;

            if (Array.isArray(data.sumber) && data.sumber.length > 0) {
                const sourceText = data.sumber.map((source) =>
                    `[${source.id}] ${source.judul}`
                ).join("; ");
                answerSources.textContent = `Sumber: ${sourceText}`;
                answerSources.hidden = false;
            }

            answer.hidden = false;
        } catch (requestError) {
            error.textContent = requestError.message || "Tidak bisa menghubungi server AI.";
            error.hidden = false;
        } finally {
            submit.querySelector("span").textContent = "Tanya";
            submit.disabled = question.value.trim().length === 0;
        }
    });
})();
</script>
@endpush
