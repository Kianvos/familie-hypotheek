<?php

return [
    'required' => 'Vul :attribute in.', 'required_if' => 'Vul :attribute in.',
    'required_with' => 'Vul ook :attribute in.', 'email' => 'Vul een geldig e-mailadres in.',
    'integer' => 'Vul een geheel getal in voor :attribute.', 'lte' => ['numeric' => ':attribute mag niet hoger zijn dan :value.'],
    'lt' => ['numeric' => 'Kies minder maanden dan de resterende looptijd.'],
    'between' => ['numeric' => 'Kies voor :attribute een getal tussen :min en :max.'],
    'date_format' => 'Controleer de datum.', 'in' => 'Kies een geldige waarde voor :attribute.',
    'min' => ['string' => 'Gebruik minimaal :min tekens voor :attribute.', 'numeric' => 'Het minimum is :min.'],
    'max' => ['string' => 'Gebruik maximaal :max tekens voor :attribute.', 'numeric' => 'Het maximum is :max.'],
    'attributes' => ['email' => 'je e-mailadres', 'password' => 'je wachtwoord', 'name' => 'de naam', 'current_password' => 'je huidige wachtwoord',
        'principal' => 'de hoofdsom in centen', 'months' => 'looptijd', 'day' => 'betaaldag', 'amount' => 'bedrag in centen', 'rate' => 'rente in basispunten',
        'interest' => 'het rentebedrag', 'purpose' => 'het leendoel', 'period' => 'de termijn', 'date' => 'de datum', 'lenders.*' => 'de naam van de geldgever', 'borrowers.*' => 'de naam van de leningnemer'],
];
