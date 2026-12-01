<?php

if (! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/** A resposta deste tipo (Content-Type) pode ter o espaço em branco colapsado? */
function compressMinifica(string $tipo): bool
{
    return $tipo === '' || stripos($tipo, 'text/html') === 0;
}

function compress()
{
    ini_set('pcre.recursion_limit', '16777');
    $CI = &get_instance();

    // Só HTML. Em JavaScript (o service worker do PWA, pwa/sw) juntar tudo
    // numa linha transforma o resto do arquivo no comentário da primeira
    // linha com //; JSON e downloads também não ganham nada com isso.
    if (! compressMinifica((string) $CI->output->get_content_type())) {
        $CI->output->_display();

        return;
    }

    $buffer = $CI->output->get_output();

    $re = '%# Collapse whitespace everywhere but in blacklisted elements.
        (?>             # Match all whitespans other than single space.
          [^\S ]\s*     # Either one [\t\r\n\f\v] and zero or more ws,
        | \s{2,}        # or two or more consecutive-any-whitespace.
        ) # Note: The remaining regex consumes no text at all...
        (?=             # Ensure we are not in a blacklist tag.
          [^<]*+        # Either zero or more non-"<" {normal*}
          (?:           # Begin {(special normal*)*} construct
            <           # or a < starting a non-blacklist tag.
            (?!/?(?:textarea|pre|script)\b)
            [^<]*+      # more non-"<" {normal*}
          )*+           # Finish "unrolling-the-loop"
          (?:           # Begin alternation group.
            <           # Either a blacklist start tag.
            (?>textarea|pre|script)\b
          | \z          # or end of file.
          )             # End alternation group.
        )  # If we made it here, we are not in a blacklist tag.
        %Six';

    $new_buffer = preg_replace($re, ' ', $buffer);

    // We are going to check if processing has working
    if ($new_buffer === null) {
        $new_buffer = $buffer;
    }

    $CI->output->set_output($new_buffer);
    $CI->output->_display();
}

/* End of file compress.php */
/* Location: ./system/application/hooks/compress.php */
