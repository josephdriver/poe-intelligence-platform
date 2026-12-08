The local English intent matcher uses MinishLab's MIT-licensed potion-base-2M, revision 389b9f64be5aa4ae7a6bc6fe95ef20ce485ae5da. model.safetensors is the original float32 embedding table. vocab.txt lists tokenizer.json WordPiece tokens in ascending ID order. The app averages token vectors for cosine similarity. There are no calls to an inference provider.

[Model, licence declaration and authors](https://huggingface.co/minishlab/potion-base-2M/tree/389b9f64be5aa4ae7a6bc6fe95ef20ce485ae5da)
