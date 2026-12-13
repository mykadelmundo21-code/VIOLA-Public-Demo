export const ACCOUNT_NAME_MAX_LENGTH = 40;

export const ACCOUNT_NAME_PATTERN =
  /^(?=.*\p{L})[\p{L}\p{M} .’'-]+$/u;

export const ACCOUNT_NAME_VALIDATION_MESSAGE =
  "Full name must be 40 characters or fewer and contain letters only. Spaces, periods, apostrophes, and hyphens are allowed.";

export const CONTACT_NUMBER_PATTERN = /^[0-9]{11}$/;

export const CONTACT_NUMBER_VALIDATION_MESSAGE =
  "Contact number is optional, but it must contain exactly 11 digits when provided.";

export const PASSWORD_PATTERN =
  /^(?=.*\p{L})(?=.*\p{N})(?=.*[^\p{L}\p{N}\s]).{8,}$/u;

export const PASSWORD_VALIDATION_MESSAGE =
  "Password must be at least 8 characters and include a letter, a number, and a special character.";
