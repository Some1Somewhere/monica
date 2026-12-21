---
id: 01MABHJDY29WD4ETSE0NQPBJ8A
title: Assistants now stop before creating somebody you already have
type: improvement
area: API
published_at: 2026-12-21T05:35:42Z
link: /docs/api/changelog
---
Until now, an assistant could write down “Meridith” while Meredith Palmer was already in your vault, and you ended up with the same person twice.

Now, creating a contact through the API or an assistant is refused when the name is close to someone already in the vault. The answer names that person, so the assistant can use them instead. When it really is somebody new, the assistant asks again and confirms it. Adding a contact yourself in Monica works as before.
