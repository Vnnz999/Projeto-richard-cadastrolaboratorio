export function somenteDigitos(valor) {
  return String(valor ?? '').replace(/\D/g, '');
}

export function formatarCpf(valor) {
  const digitos = somenteDigitos(valor).slice(0, 11);

  return digitos
    .replace(/^(\d{3})(\d)/, '$1.$2')
    .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
    .replace(/\.(\d{3})(\d{1,2})$/, '.$1-$2');
}

/**
 * Mesmo cálculo de dígito verificador usado no backend (PHP).
 * A validação no navegador é apenas conveniência: a fonte da verdade é a API.
 */
export function cpfValido(valor) {
  const digitos = somenteDigitos(valor);

  if (digitos.length !== 11 || /^(\d)\1{10}$/.test(digitos)) {
    return false;
  }

  const calcularDigito = (comprimento) => {
    let soma = 0;

    for (let indice = 0; indice < comprimento; indice += 1) {
      soma += Number(digitos[indice]) * (comprimento + 1 - indice);
    }

    const resto = soma % 11;
    return resto < 2 ? 0 : 11 - resto;
  };

  return calcularDigito(9) === Number(digitos[9])
    && calcularDigito(10) === Number(digitos[10]);
}
