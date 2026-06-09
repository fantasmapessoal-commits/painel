async function gerarPixNoPainel(dados = {}) {
  const response = await fetch("/api/criar-pix.php", {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
    },
    body: JSON.stringify({
      amount_cents: dados.amount_cents || 1000,
      description: dados.description || "Pagamento do site",
      code: dados.code || "produto-principal",
      customer: {
        name: dados.name || "Cliente Teste",
        email: dados.email || "cliente@example.com",
        phone: dados.phone || "11999999999",
        document: dados.document || "05531510101",
      },
    }),
  });

  const data = await response.json().catch(() => null);

  if (!response.ok || !data || data.success === false) {
    throw new Error((data && data.message) || "Não foi possível gerar o Pix.");
  }

  return data;
}

async function marcarPixComoCopiado(payment) {
  if (!payment) return;

  await fetch("/api/pix-status.php", {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
    },
    body: JSON.stringify({
      panel_payment_id: payment.panel_payment_id || payment.panel_pix_id || payment.id || "",
      panel_reference: payment.panel_reference || payment.reference || payment.identifier || "",
      transaction_id: payment.transaction_id || "",
    }),
    keepalive: true,
  }).catch(() => {});
}

function qrImageFromPayment(payment) {
  if (payment.qr_code_base64) {
    return payment.qr_code_base64.startsWith("data:image")
      ? payment.qr_code_base64
      : `data:image/png;base64,${payment.qr_code_base64}`;
  }

  return payment.qr_code_url || "";
}

// Exemplo de uso:
// const payment = await gerarPixNoPainel({ amount_cents: 1990, name, email, phone, document });
// document.querySelector("#pix-code").value = payment.pix_code;
// document.querySelector("#pix-qr").src = qrImageFromPayment(payment);
// await navigator.clipboard.writeText(payment.pix_code);
// await marcarPixComoCopiado(payment);
