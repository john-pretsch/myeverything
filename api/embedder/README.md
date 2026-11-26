# Embedding sidecar

`embed.py` turns text into 384-dim unit vectors with `all-MiniLM-L6-v2` (ONNX,
CPU). Laravel calls it from `news:embed` (never from a web request).

One-time setup on a new host (the venv and model are not in git):

    python3 -m venv storage/embedder/venv
    storage/embedder/venv/bin/pip install onnxruntime tokenizers numpy
    mkdir -p storage/embedder/model
    curl -L -o storage/embedder/model/model.onnx https://huggingface.co/sentence-transformers/all-MiniLM-L6-v2/resolve/main/onnx/model.onnx
    curl -L -o storage/embedder/model/tokenizer.json https://huggingface.co/sentence-transformers/all-MiniLM-L6-v2/resolve/main/tokenizer.json

Test: `echo '["hello world"]' | storage/embedder/venv/bin/python embedder/embed.py`
