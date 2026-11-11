<?php
// Explicit API method/path contracts; numeric resource IDs are matched in the dispatcher.
return [
 'GET /chat','GET /chat/badges','POST /chat','GET /chat/{id}','POST /chat/{id}/messages','POST /chat/{id}/read','GET /chat/images/{id}',
 'GET /support/{id}','POST /support/{id}/read','GET /support/badges','POST /assistant','GET /philippines',
 'GET /session','POST /login','POST /logout','POST /register','POST /demo-login','GET /catalog','GET /cart','POST /cart',
 'POST /catalog/{id}/image','GET /product-image/{key}',
 'GET /workspace','GET /orders','POST /orders','GET /orders/{id}','POST /orders/{id}/action',
 'POST /orders/{id}/returns','GET /orders/{id}/tracking','GET /returns','POST /returns/{id}/action',
 'POST /returns/{id}/photo','GET /returns/{id}/photo','GET /returns/{id}/tracking',
 'GET /addresses','POST /addresses','DELETE /addresses/{id}',
 'POST /inventory','POST /catalog','POST /catalog/{id}','POST /variants','POST /variants/{id}',
 'GET /cash','POST /cash','POST /cash/{id}/review','POST /users/{id}',
 'POST /notifications/read','GET /audit',
];
