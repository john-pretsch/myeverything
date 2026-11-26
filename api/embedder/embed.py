"""Sentence-embedding sidecar for the news interest model.

Reads a JSON array of strings from stdin and writes a JSON array of unit-length
384-dim vectors (all-MiniLM-L6-v2: mean pooling over tokens, then L2 normalise).
Run with the venv in storage/embedder (see embedder/README.md).
"""
import json
import sys
from pathlib import Path

import numpy as np
import onnxruntime as ort
from tokenizers import Tokenizer

MODEL_DIR = Path(__file__).resolve().parent.parent / "storage" / "embedder" / "model"
MAX_TOKENS = 256
BATCH = 32


def load():
    tokenizer = Tokenizer.from_file(str(MODEL_DIR / "tokenizer.json"))
    tokenizer.enable_truncation(max_length=MAX_TOKENS)
    tokenizer.enable_padding()
    options = ort.SessionOptions()
    options.intra_op_num_threads = 1
    session = ort.InferenceSession(
        str(MODEL_DIR / "model.onnx"), options, providers=["CPUExecutionProvider"]
    )
    return tokenizer, session


def embed(tokenizer, session, texts):
    out = []
    for start in range(0, len(texts), BATCH):
        encodings = tokenizer.encode_batch(texts[start : start + BATCH])
        ids = np.array([e.ids for e in encodings], dtype=np.int64)
        mask = np.array([e.attention_mask for e in encodings], dtype=np.int64)
        hidden = session.run(
            None,
            {
                "input_ids": ids,
                "attention_mask": mask,
                "token_type_ids": np.zeros_like(ids),
            },
        )[0]
        weights = mask[:, :, None].astype(np.float32)
        pooled = (hidden * weights).sum(axis=1) / np.clip(weights.sum(axis=1), 1e-9, None)
        pooled /= np.clip(np.linalg.norm(pooled, axis=1, keepdims=True), 1e-12, None)
        out.extend(pooled.tolist())
    return out


def main():
    texts = json.load(sys.stdin)
    if not texts:
        print("[]")
        return
    tokenizer, session = load()
    json.dump(embed(tokenizer, session, texts), sys.stdout)


if __name__ == "__main__":
    main()
