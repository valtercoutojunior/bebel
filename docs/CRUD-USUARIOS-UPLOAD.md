# CRUD de usuários e upload de imagens

Documentação do gerenciamento administrativo de usuários e do fluxo de upload
de avatar.

## Visão geral

- **Controller:** `app/Controllers/Admin/UsuarioController.php`
- **Validação:** `app/Requests/UsuarioRequest.php`
- **Model:** `app/Models/UsuarioModel.php`
- **Biblioteca de upload:** `app/Bibliotecas/Upload.php`
- **Views:** `templates/admin/views/usuarios/`
- **Tabela:** `usuarios` (soft delete via `deletado_em`)

O formulário usa `enctype="multipart/form-data"`, envia o token CSRF e alterna
entre cadastro e edição conforme o contexto.

## Rotas

Todas as rotas ficam sob `BASE_URL_ADMIN` (`BASE_PATH` + `/admin`).

| Método | Rota | Ação | Permissão exigida |
|---|---|---|---|
| GET | `/admin/usuarios` | Listagem paginada | `usuarios_index` |
| GET | `/admin/usuarios/datatable` | JSON para a tabela server-side | `usuarios_index` |
| GET | `/admin/usuario/cadastrar` | Formulário de cadastro | `usuarios_cadastrar` |
| POST | `/admin/usuario/armazenar` | Salvar novo usuário | `usuarios_cadastrar` |
| GET | `/admin/usuario/editar/{id}` | Formulário de edição | `usuarios_editar` |
| POST | `/admin/usuario/atualizar/{id}` | Atualizar usuário | `usuarios_editar` |
| GET | `/admin/usuario/detalhes/{id}` | Detalhes, níveis e timeline | `usuarios_detalhes` |
| POST | `/admin/usuario/deletar/{id}` | Mover para a lixeira | `usuarios_deletar` |
| GET | `/admin/usuario/lixeira` | Listar usuários excluídos | `usuarios_deletar` |
| POST | `/admin/usuario/restaurar/{id}` | Restaurar da lixeira | `usuarios_deletar` |
| POST | `/admin/usuario/excluir-permanente/{id}` | Excluir definitivamente | `usuarios_deletar` |

Os formulários e detalhes podem ser carregados como fragmento HTML quando a
requisição envia `fragmento=1` ou o header `X-Requested-With: XMLHttpRequest`.
A interface usa esses fragmentos nos modais da listagem.

## Campos e validações

`UsuarioRequest::prepararParaValidacao()` remove a máscara do CPF antes da
validação (`Helpers::limparNumero`), e o controller grava apenas os dígitos.

| Campo | Regras | Observações |
|---|---|---|
| `nome` | obrigatório, string, máx. 150 | Texto exibido nas listagens e no avatar |
| `email` | obrigatório, e-mail, máx. 150, único | Na edição ignora o próprio `id` |
| `telefone` | opcional, string, máx. 20 | Máscara no cliente |
| `cpf` | opcional, `cpf`, único | Validado por `Helpers::validarCpf`; vazio vira `NULL` |
| `biografia` | opcional, string | — |
| `cep` | opcional, string, máx. 9 | Consulta ViaCEP no blur |
| `endereco` | opcional, string, máx. 150 | — |
| `numero` | opcional, string, máx. 10 | — |
| `bairro` | opcional, string, máx. 100 | — |
| `cidade` | opcional, string, máx. 100 | — |
| `uf` | opcional, uma das 27 UFs | — |
| `complemento` | opcional, string, máx. 150 | — |
| `observacao` | opcional, string, máx. 1000 | — |
| `senha` | obrigatória no cadastro, opcional na edição; mín. 6, máx. 50, confirmada | Na edição, vazio mantém a senha atual |
| `senha_confirmation` | deve ser igual a `senha` | — |
| `status` | obrigatório, `ativo`, `inativo` ou `bloqueado` | — |
| `niveis` | opcional, array | Sincronizado após salvar o usuário |

O controller remove `niveis` antes de salvar o usuário e chama
`$usuario->sincronizarNiveis($niveis)` depois. A senha é armazenada com
`Helpers::gerarSenha()`.

## Upload de avatar

### Formulário

Arquivo: `templates/admin/views/usuarios/_formulario_conteudo.html`.

- Input `type="file"`, `name="avatar"`, `id="avatarUsuario"`, `accept="image/*"`.
- Pré-visualização inicial:
  - usuário com avatar: `url(usuario.avatar)`;
  - sem avatar: `uploads/avatares/no-avatar.png`.
- Texto de orientação: **JPG, PNG ou WebP · até 3 MB**.
- Na edição, quando existe avatar cadastrado, aparece o checkbox
  `name="remover_avatar"` com `value="1"`.

O arquivo `_formulario_scripts.html`:

- mostra a imagem escolhida imediatamente com `FileReader` (sem enviar ao
  servidor);
- ao marcar “Remover avatar atual”, restaura o preview para
  `data-avatar-padrao` (`no-avatar.png`);
- aplica máscaras de telefone, CPF e CEP e consulta o ViaCEP.

### Processamento no servidor

No cadastro (`armazenar`) e na edição (`atualizar`), o controller verifica
`$request->request()->hasFile('avatar')` e chama `processarUploadAvatar()`.
A biblioteca `Upload` é configurada assim:

```php
$upload
    ->arquivo($file)
    ->diretorio(dirname(__DIR__, 3) . '/uploads')
    ->subDiretorio('avatares')
    ->tamanhoMaximo(3)      // 3 MB
    ->formato('webp')
    ->qualidade(85)
    ->cortar(320, 320)      // recorte quadrado centralizado
    ->enviar();
```

Resultado em caso de sucesso:

- arquivo salvo em `uploads/avatares/`;
- nome aleatório de 32 caracteres hexadecimais + `.webp`;
- caminho gravado no campo `avatar`: `/uploads/avatares/<nome>.webp`;
- imagem convertida para WebP, com qualidade 85 e crop centralizado 320×320.

Se o upload falhar, o controller registra a mensagem de erro e redireciona de
volta ao formulário, sem criar/atualizar o usuário com o arquivo inválido.

### Regras da biblioteca `Upload`

`App\Bibliotecas\Upload` valida antes de salvar:

- presença dos campos do upload e `UPLOAD_ERR_OK`;
- arquivo enviado por HTTP válido (`is_uploaded_file`) e legível;
- extensão permitida: imagens `jpg`, `jpeg`, `png`, `webp`, `gif`
  (a interface orienta JPG, PNG ou WebP);
- MIME real via `finfo` compatível com a extensão;
- bloqueio de extensões de script (PHP, JS, executáveis, `.htaccess`, etc.);
- tamanho máximo configurado (3 MB para avatares);
- imagem válida via `getimagesize`, dimensões positivas e memória suficiente;
- correção de orientação EXIF em JPEG quando a extensão `exif` está disponível.

Para gerar/processar imagens é necessária a extensão **GD** do PHP. O `.htaccess`
de `uploads/` bloqueia execução de scripts e listagem de diretórios.

### Regras de atualização

Na edição de um usuário existente:

1. **Novo arquivo enviado:** o novo avatar é processado, o arquivo antigo é
   removido fisicamente (se existir) e o campo `avatar` recebe o novo caminho.
2. **Sem novo arquivo e sem remoção:** o avatar atual é mantido.
3. **`remover_avatar=1`:** o arquivo atual é removido fisicamente e o campo
   `avatar` fica `NULL`; as views passam a exibir `no-avatar.png`.

Se houver novo arquivo e o checkbox de remoção marcado ao mesmo tempo, o novo
upload tem precedência e substitui o avatar.

O fallback `uploads/avatares/no-avatar.png` é apenas visual e não deve ser
gravado no campo `avatar`.

### Exclusão e restauração

- `deletar()` faz **soft delete** (`deletado_em` preenchido); o arquivo de
  avatar não é removido.
- `restaurar()` limpa `deletado_em`.
- `excluirPermanente()` remove o registro do banco; o controller também não
  remove o arquivo de avatar do disco. Se for necessário limpar arquivos órfãos,
  faça isso separadamente.

### Fallback na listagem JSON

As views Twig usam `uploads/avatares/no-avatar.png` quando `avatar` está vazio.
O endpoint `/admin/usuarios/datatable` (`renderAvatarCell`) usa atualmente
`https://ui-avatars.com/api/?name=...` como fallback para gerar as iniciais na
célula da tabela.

## Avatar nos perfis (autoatendimento)

O mesmo fluxo de upload é usado em:

- **Painel admin:** `POST /admin/perfil/avatar` e
  `POST /admin/perfil/avatar/remover` (`Admin\PerfilController`);
- **Painel do usuário:** `POST /painel/perfil/avatar`
  (`PainelController@avatar`).

Ambos usam `Upload` com as mesmas configurações de avatar (WebP, 320×320,
qualidade 85, máximo 3 MB).

## Observações de segurança e manutenção

- Mantenha `uploads/.htaccess` no lugar; ele impede execução de scripts na pasta.
- Os uploads reais são ignorados pelo Git (`.gitignore`), com exceção dos
  arquivos de fallback e `.gitkeep` das pastas.
- Se o seeder de desenvolvimento atribuir `avatar` a usuários sem gerar as
  imagens correspondentes, as views exibem o fallback visual; rode
  `php scripts/seeder.php --imagens` para gerar imagens demo.
- Ao excluir um usuário permanentemente, avalie remover o arquivo de avatar
  associado para evitar arquivos órfãos em `uploads/avatares/`.
