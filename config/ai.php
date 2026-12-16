<?php

declare(strict_types=1);

$provider = env('AI_CHAT_PROVIDER', 'ollama');

return [
    // Preferensi awal kotak percakapan. Pengguna dapat beralih ke tanya jawab model.
    'local_tools_only' => env('CHAT_LOCAL_TOOLS_ONLY', false),
    'text_index_only' => env('TEXT_INDEX_ONLY', false),
    // Ollama berada di jaringan Docker bersama aplikasi dan worker.
    'ollama_url' => env('OLLAMA_URL', 'http://ollama:11434'),
    'ollama_timeout' => (int) env('OLLAMA_TIMEOUT', 600),
    'chat_provider' => $provider,
    'senopati_key' => env('SENOPATI_API_KEY'),
    'chat_model' => $provider === 'senopati' ? 'qwen3:14b' : env('OLLAMA_CHAT_MODEL', 'qwen3.5:2b'),
    // Nama model pembentuk vektor embedding untuk pengindeksan serta pencarian.
    'embed_model' => env('OLLAMA_EMBED_MODEL', 'qwen3-embedding:0.6b'),
    // Batas percobaan ulang kegagalan dan acuan batas revisi workflow.
    'max_retries' => (int) env('AI_MAX_RETRIES', 2),
    // Batas jumlah artikel yang dapat dipilih dalam satu proyek.
    'max_papers' => (int) env('AI_MAX_PAPERS', 20),
    // Tingkat variasi jawaban model; nilai kecil menjaga hasil lebih konsisten.
    'temperature' => (float) env('AI_TEMPERATURE', 0.2),
    // Ukuran maksimum PDF yang diterima, dalam megabyte.
    'max_pdf_mb' => (int) env('PDF_MAX_UPLOAD_MB', 20),
    // Panjang sasaran potongan teks dokumen, dalam karakter.
    'chunk_size' => (int) env('RAG_CHUNK_SIZE', 1200),
    // Jumlah karakter yang dipertahankan antar potongan agar konteks tidak terputus.
    'chunk_overlap' => (int) env('RAG_CHUNK_OVERLAP', 200),
    // Jumlah maksimum cuplikan sumber yang diambil untuk menjawab pertanyaan.
    'retrieval_limit' => (int) env('RAG_RETRIEVAL_LIMIT', 6),
    // Batas pemanggilan alat dalam satu eksekusi agen.
    'max_tool_calls' => (int) env('AI_MAX_TOOL_CALLS', 40),
    // Token opsional untuk penelusuran literatur melalui OpenAlex.
    'openalex_key' => env('OPENALEX_API_KEY'),
    // Batas tunggu API akademik dalam detik.
    'academic_timeout' => (int) env('ACADEMIC_API_TIMEOUT', 15),
    // Batas total potongan sumber per artikel sebelum analisis ditolak.
    'max_document_chunks' => (int) env('AI_MAX_DOCUMENT_CHUNKS', 1000),
    // Batas token respons yang diminta dari model.
    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 4096),
    // Alamat layanan penyimpanan dan pencarian vektor Qdrant.
    'qdrant_url' => env('QDRANT_URL', 'http://127.0.0.1:6333'),
    // Kunci akses Qdrant yang dikirim pada permintaan layanan.
    'qdrant_api_key' => env('QDRANT_API_KEY'),
    // Awalan nama koleksi aplikasi; layanan menambahkan identitas model dan dimensi.
    'qdrant_collection' => env('QDRANT_COLLECTION', 'researchmate'),
    // Batas tunggu permintaan Qdrant dalam detik.
    'qdrant_timeout' => (int) env('QDRANT_TIMEOUT', 15),
];
