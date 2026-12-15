{{-- Members of the x-data of a passkey form: WebAuthn takes bytes, and the server sends and reads base64url. --}}
decode(value) { return Uint8Array.from(atob(value.replaceAll('-', '+').replaceAll('_', '/')), (character) =>
character.charCodeAt(0)); }, encode(buffer) { return btoa(String.fromCharCode(...new
Uint8Array(buffer))).replaceAll('+', '-').replaceAll('/', '_').replaceAll('=', ''); },
