# PrestaShop Marketplace - ficha de producto, español

Versión 0.3.0. Traducción de `MARKETPLACE_LISTING_EN.md`; cambiar los cuatro idiomas a la vez.

## Nombre

Chatbot IA para WhatsApp e Instagram - DoWaba

## Descripción corta

Chatbot con IA que responde a sus clientes en WhatsApp e Instagram 24/7 con precios, stock y estado de pedidos de su tienda. También puede tomar pedidos en el chat. Sin suscripción: solo paga las respuestas.

## Ventajas para el comerciante

Sus clientes ya preguntan por WhatsApp e Instagram: ¿hay stock?, ¿qué talla?, ¿dónde está mi paquete? DoWaba AI les responde a cualquier hora con los datos reales de su tienda.

- Responda antes: el asistente contesta de día y de noche, también mientras usted prepara los envíos.
- Venda en el chat: muestra productos con foto, precio y enlace, y puede preparar un pedido. El pedido se crea solo después del sí del cliente.
- Datos siempre correctos: precios, variantes y stock se leen en su tienda en el momento de la pregunta. Sin exportar el catálogo y sin copias que actualizar.
- Usted mantiene el control: lectura y pedidos son dos ajustes separados. Los pedidos en el chat están desactivados hasta que usted los active.
- Sin suscripción: cargue saldo y pague por respuesta, o use su propia clave de Gemini u OpenAI.

## Ventajas para los clientes

- Una respuesta rápida en la aplicación que usan cada día.
- Fotos, tallas, colores y stock sin buscar en la web.
- Estado del pedido y seguimiento del paquete sin esperar al horario de oficina.
- Un resumen claro con envío y total antes de cada pedido.

## Características

Productos
- Búsqueda por palabras, categoría, referencia o EAN
- Ficha con fotos, características y todas las variantes, cada una con su precio y su stock
- Comparación de 2 o 3 productos
- Consulta de stock

Pedidos
- Estado del pedido con artículos, transportista y enlace de seguimiento
- Pedido en el chat: impuestos reales, gastos de envío reales de sus transportistas, importe mínimo, resumen y confirmación
- Pago contra reembolso, por transferencia o por cheque, según la configuración de su tienda. Para pagar con tarjeta, el asistente envía el enlace del producto
- Funciona con compra como invitado, provincias y DNI/NIF cuando el país lo exige

Clientes
- Reconoce en WhatsApp a los clientes habituales por su número verificado
- Les recuerda los productos que dejaron en el carrito cuando escriben
- Los datos de un pedido solo se dan con el correo del pedido o, en WhatsApp, al número de teléfono del pedido

Seguridad
- La clave API se guarda solo como hash; restricción por IP opcional
- Dos confirmaciones simultáneas crean un solo pedido
- Registro de solicitudes sin datos de clientes, que se borra automáticamente

Idiomas
- Páginas del módulo en español, inglés, francés, italiano, alemán, polaco y turco
- El asistente responde en el idioma del cliente

## Instalación

1. Instale el módulo y haga clic en Configurar. Después encontrará la página en el menú: Servicio al cliente > DoWaba AI.
2. Haga clic en «Empezar», escriba su correo electrónico y el código de 6 cifras que reciba. Su cuenta de DoWaba queda abierta.
3. En la misma página, pregunte a su asistente por un producto de su tienda.
4. Conecte WhatsApp o Instagram.

Todo se hace en su back office. No se envía nada a DoWaba antes de que haga clic en «Empezar»; la página indica qué se enviará.

La conexión tarda unos minutos. WhatsApp o Instagram pueden necesitar más tiempo para aprobar su número o cuenta.

## Otros (costes y requisitos)

- El asistente funciona en el servicio DoWaba. Se necesita una cuenta gratuita de DoWaba. El panel de DoWaba está en inglés, francés, italiano, alemán y otros idiomas; todavía no en español.
- Las respuestas de la IA se pagan aparte de esta compra: saldo prepago desde 5 USD, o su propia clave de Gemini u OpenAI. Las cuentas nuevas reciben un pequeño saldo de prueba. Cuando el saldo se agota, el asistente se detiene; no hay cobros automáticos.
- WhatsApp puede cobrar sus propias tarifas, por ejemplo por los mensajes de campaña.
- La tienda debe ser accesible en internet con https.
- PHP 7.1 o más reciente.

## Palabras clave

whatsapp, chatbot, chatbot ia, instagram, chat en vivo, chatgpt, atención al cliente, seguimiento de pedidos, carrito abandonado, asistente virtual
